<?php

namespace App\Actions\Ingest;

use App\Actions\Discord\AnnounceSessionFacts;
use App\Jobs\RebuildCharacterSales;
use App\Jobs\ReconcileCharacterClaims;
use App\Jobs\RefreshCharacterFeats;
use App\Jobs\RefreshRollups;
use App\Models\AddonDay;
use App\Models\Part;
use App\Support\Database\BinaryValue;
use App\Support\DecodedSession;
use App\Support\PartTool;
use App\Support\SharingGroup;
use App\Support\WorkDir;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class DecodeSession
{
    /** @var list<string> the `body` column of the session parts the run decodes */
    private array $decodeBodies = [];

    public function __construct(
        private readonly PartTool $tool,
        private readonly StoreDecodedSession $store,
        private readonly StoreImportedRecords $imports,
        private readonly StoreFishingLines $fishing,
        private readonly StoreAddonClaims $claims,
        private readonly StoreAddonErrors $errors,
        private readonly AddonClaimSiblings $siblings,
        private readonly AnnounceSessionFacts $announce,
    ) {}

    /**
     * Decode the stored parts of one session of one character and replace the session's rows with the result.
     * With no part left it removes the session's rows. Safe to run twice: the same parts give the same rows.
     * The parts of groups `imports`, `fishing` and `counts` are keyed by the start of a UTC day and go to their own
     * tables, and the catches in a session's `addons` parts go to the fishing lines too. Every decode replaces the
     * key's fishing lines, so a removed part takes its lines with it. A key that held `counts` parts decodes them again
     * even when none is left, which drops the claims only they carried. Whatever the decode did, the claims of the
     * character and of the characters linked to it are reconciled afterwards (docs/DESIGN.md, Reconcile), and a character
     * whose `counts` day holds no claim is reconciled once to stamp the day. The character's sales and holdings are
     * queued to be built again too, which covers the imported records a decode stores (docs/DESIGN.md, Sales and
     * holdings); the rebuild does nothing when the parts are the ones its rows came from. A backfill decode queues the
     * feats, sales and reconcile jobs on the backfill queue, so a batch shares one run of each per character. A decode
     * that is not a backfill publishes the facts a webhook may announce (docs/DESIGN.md, Discord webhooks) last, so a failure
     * there cannot keep the other jobs from being queued.
     */
    public function handle(int $characterId, int $sessionStart, bool $backfill = false): void
    {
        $window = $this->decode($characterId, $sessionStart);
        if ($window !== null) {
            RefreshCharacterFeats::dispatch($characterId, $backfill);
            RefreshRollups::dispatch($window['from'], $window['until']);
        }
        RebuildCharacterSales::dispatch($characterId, $backfill);
        if ($this->siblings->handle($characterId) !== [] || AddonDay::query()->where('character_id', $characterId)->whereNull('reconcile_version')->exists()) {
            ReconcileCharacterClaims::dispatch($characterId, $backfill);
        }
        if ($window !== null && ! $backfill) {
            $this->announce->handle($characterId, $sessionStart);
        }
    }

    /**
     * Run the decode under the character's row lock, from before the parts are read to after the rows are stored:
     * the lock a removal also takes before it deletes (`Character::lockedInOrder`), so a group removed while the
     * decode runs waits instead of leaving stored rows that name parts which no longer exist. The lock spans the
     * decoder run and is bounded by the job's timeout. Null when the character is gone; there is nothing left to
     * decode for it.
     *
     * @return array{from: int, until: int}|null epoch seconds the rollups must look at again
     */
    private function decode(int $characterId, int $sessionStart): ?array
    {
        return DB::transaction(function () use ($characterId, $sessionStart): ?array {
            if (! DB::table('characters')->where('id', $characterId)->lockForUpdate()->exists()) {
                return null;
            }

            return $this->decodeLocked($characterId, $sessionStart);
        });
    }

    /**
     * The decode itself, under the lock the caller holds: read every part, replace the fishing lines, the imported
     * rows and the claims of the session's day, decode the session's own parts and store the result.
     *
     * @return array{from: int, until: int}|null epoch seconds the rollups must look at again
     */
    private function decodeLocked(int $characterId, int $sessionStart): ?array
    {
        $bodies = [];
        $imported = [];
        $fishing = [];
        $catches = [];
        $counts = [];
        $errors = [];
        $partIds = [];
        $importedIds = [];
        $fishingIds = [];
        $countsIds = [];
        $errorsIds = [];
        $bytes = 0;
        $lines = 0;
        $parts = Part::query()
            ->where('character_id', $characterId)
            ->where('session_start', $sessionStart)
            ->orderBy('group_key')
            ->orderBy('id')
            ->get(['id', 'group_key', 'body', 'lines', 'raw_bytes']);
        $maxParts = (int) config('scarlet.ingest.max_parts_per_session');
        $maxBytes = (int) config('scarlet.ingest.max_session_bytes');
        $maxLines = (int) config('scarlet.ingest.max_session_lines');
        foreach ($parts as $part) {
            $id = bin2hex((string) BinaryValue::read($part->getAttributes()['id']));
            $bytes += (int) $part->getAttributes()['raw_bytes'];
            $lines += (int) $part->getAttributes()['lines'];
            if ($parts->count() > $maxParts || $bytes > $maxBytes || $lines > $maxLines) {
                throw new RuntimeException("session {$sessionStart} of character {$characterId} is over the ingest limits");
            }
            if ($part->group_key === SharingGroup::IMPORTS) {
                $imported[] = $part->body();
                $importedIds[] = $id;

                continue;
            }
            if ($part->group_key === SharingGroup::FISHING) {
                $fishing[] = $part->body();
                $fishingIds[] = $id;

                continue;
            }
            if ($part->group_key === SharingGroup::COUNTS) {
                $counts[] = $part->body();
                $countsIds[] = $id;

                continue;
            }
            if ($part->group_key === SharingGroup::ERRORS) {
                $errors[] = $part->body();
                $errorsIds[] = $id;

                continue;
            }
            if ($part->group_key === SharingGroup::ADDONS) {
                $catches[] = $part->body();
            }
            $bodies[] = $part->body();
            $partIds[] = $id;
        }

        $fishingInput = [...$fishing, ...$catches];
        $this->fishing->handle($characterId, $sessionStart, $fishingInput === [] ? [] : $this->tool->decodeFishing($fishingInput), $fishingIds);

        if ($imported !== [] || $parts->isEmpty()) {
            $this->imports->handle($characterId, $sessionStart, $imported === [] ? [] : $this->tool->importRows($imported), $importedIds);
        }
        if ($counts !== [] || AddonDay::query()->where('character_id', $characterId)->where('day_key', $sessionStart)->exists()) {
            $this->claims->handle($characterId, $sessionStart, $counts === [] ? [] : $this->tool->decodeCounts($counts), $countsIds);
        }
        if ($errors !== [] || DB::table('addon_errors')->where('character_id', $characterId)->where('session_start', $sessionStart)->exists()) {
            $this->errors->handle($characterId, $sessionStart, $errors === [] ? [] : $this->tool->decodeErrors($errors), $errorsIds);
        }
        if ($bodies === [] && ($imported !== [] || $fishing !== [] || $counts !== [])) {
            return null;
        }

        $decoded = DecodedSession::empty();
        if ($bodies !== []) {
            $this->decodeBodies = $bodies;
            $output = $this->decodeInto($characterId, $sessionStart);
            try {
                $decoded = DecodedSession::parseFile($output);
            } finally {
                is_file($output) && unlink($output);
            }
        }

        try {
            return $this->store->handle($characterId, $sessionStart, $decoded, $partIds);
        } finally {
            $decoded->dispose();
        }
    }

    /** Decode into a work file under the ingest work dir; the caller unlinks it. */
    private function decodeInto(int $characterId, int $sessionStart): string
    {
        $file = WorkDir::file('scarlet-decode-');
        try {
            $this->tool->decode($this->decodeBodies, $file);
        } catch (Throwable $e) {
            is_file($file) && unlink($file);

            throw new RuntimeException("cannot decode session {$sessionStart} of character {$characterId}: {$e->getMessage()}", previous: $e);
        }

        return $file;
    }
}
