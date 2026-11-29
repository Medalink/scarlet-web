<?php

namespace App\Actions\Upload;

use App\Jobs\IngestSession;
use App\Models\Character;
use App\Models\Install;
use App\Models\Part;
use App\Support\Database\BinaryValue;
use App\Support\Database\PartIds;
use App\Support\Exceptions\ApiException;
use App\Support\GroupRefusals;
use App\Support\PartClaims;
use App\Support\PartTool;
use App\Support\SessionWindow;
use App\Support\SharingGroups;
use App\Support\UploadQuota;
use App\Support\WantedParts;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class StoreParts
{
    private const int ROWS_PER_INSERT = 100;

    public function __construct(
        private readonly PartTool $tool,
        private readonly GroupRefusals $refusals,
        private readonly SharingGroups $groups,
        private readonly UploadQuota $quota,
    ) {}

    /**
     * Step 3 of the upload protocol: open the batch, check every part against what the last manifest
     * asked for, store the new ones and queue one decode per session that got a part. Repeating a
     * request stores nothing and answers the same. The install claims every part of the request, new or already held,
     * under the name of the manifest that asked for the character's parts, or the name the part's text names when the
     * cache lost it (ClaimScope).
     * The child unwraps only the parts the checks accept and the server does not hold yet, so a batch of strangers
     * or of parts already stored costs the inflate alone, and so does one the quota would refuse. The quota is billed
     * for the work the request did.
     *
     * @return array{stored: list<string>, created: int}
     */
    public function handle(Install $install, string $batch): array
    {
        $directory = rtrim((string) config('scarlet.work_dir'), '/\\').DIRECTORY_SEPARATOR.'scarlet-batch-'.Str::random(16);
        File::ensureDirectoryExists($directory);

        try {
            File::put($directory.DIRECTORY_SEPARATOR.'batch.zst', $batch);
            [$acceptable, $held] = $this->known($install);
            $opened = $this->tool->unbatch(
                $directory.DIRECTORY_SEPARATOR.'batch.zst',
                $directory,
                array_diff_key($acceptable, $held),
                (int) config('scarlet.upload.max_inflated_bytes'),
                $this->quota->room($install),
                $this->quota->partCharge(),
            );
            $owners = $this->check($install, $opened['parts'], $acceptable);

            return $this->store($install, $opened['parts'], $owners, $directory, $opened['work']);
        } finally {
            File::deleteDirectory($directory);
        }
    }

    /**
     * What the last manifest asked for, and what is already stored (a repeated request is a
     * no-op), per character: the ids the request may carry, and the stored ones among them.
     *
     * @return array{array<string, int>, array<string, int>} both keyed by lower-case hex id
     */
    private function known(Install $install): array
    {
        $wanted = [];
        $held = [];
        foreach ($install->characters as $character) {
            $wanted += WantedParts::ids($install->id, $character->id);
            $held += array_flip(PartIds::held($character->id));
        }

        return [$wanted + $held, $held];
    }

    /**
     * Each part goes to the character whose manifest asked for it or that holds it, whatever name its header carries:
     * a renamed character's parts keep their former name, which another character may hold by now.
     *
     * @param  list<array{id: string, character: string, session: int, group: string, lines: int, raw_bytes: int}>  $parts
     * @param  array<string, int>  $acceptable
     * @return array<string, Character> by lower-case hex part id
     */
    private function check(Install $install, array $parts, array $acceptable): array
    {
        $refused = $this->refusals->among($install, array_values(array_unique(array_column($parts, 'group'))));
        if ($refused !== []) {
            throw ApiException::groupRefused($refused);
        }

        SessionWindow::assertContains($parts);

        $ownerOf = $this->owners($install);
        $owners = [];
        foreach ($parts as $part) {
            if (! $this->groups->has($part['group'])) {
                throw ApiException::unknownGroup($part['group']);
            }
            if (! isset($ownerOf[$part['id']]) || ! isset($acceptable[$part['id']])) {
                throw ApiException::partNotRequested($part['id']);
            }
            $owners[$part['id']] = $ownerOf[$part['id']];
        }

        return $owners;
    }

    /** @return array<string, Character> the install's characters by the lower-case hex ids each asked for or holds, asked first */
    private function owners(Install $install): array
    {
        $wanted = [];
        $held = [];
        foreach ($install->characters as $character) {
            $wanted += array_fill_keys(array_keys(WantedParts::ids($install->id, $character->id)), $character);
            $held += array_fill_keys(PartIds::held($character->id), $character);
        }

        return $wanted + $held;
    }

    /**
     * @param  list<array{id: string, character: string, session: int, group: string, lines: int, raw_bytes: int}>  $parts
     * @param  array<string, Character>  $owners  by lower-case hex part id
     * @param  array{bytes: int, rows: int, parts: int}  $work  the inflated bytes, rows and parts the request stores
     * @return array{stored: list<string>, created: int}
     */
    private function store(Install $install, array $parts, array $owners, string $directory, array $work): array
    {
        $held = [];
        foreach (array_unique(array_map(fn (Character $character): int => $character->id, $owners)) as $characterId) {
            $held += array_flip(PartIds::held($characterId));
        }
        $new = array_values(array_filter($parts, fn (array $part): bool => ! isset($held[$part['id']])));

        if ($new !== []) {
            $this->quota->assertRoom($install, $work['bytes'], $work['rows'], $work['parts']);
            foreach ($new as $part) {
                if (! is_file($directory.DIRECTORY_SEPARATOR.$part['id'].'.zst')) {
                    throw ApiException::invalidBatch("part {$part['id']} was not stored while the request ran; send it again.");
                }
            }

            DB::transaction(function () use ($install, $new, $owners, $directory, $work): void {
                foreach (array_chunk($new, self::ROWS_PER_INSERT) as $chunk) {
                    Part::query()->insertOrIgnore(array_map(fn (array $part): array => [
                        'id' => BinaryValue::bind((string) hex2bin($part['id'])),
                        'character_id' => $owners[$part['id']]->id,
                        'session_start' => $part['session'],
                        'group_key' => $part['group'],
                        'lines' => $part['lines'],
                        'raw_bytes' => $part['raw_bytes'],
                        'body' => BinaryValue::bind((string) file_get_contents($directory.DIRECTORY_SEPARATOR.$part['id'].'.zst')),
                    ], $chunk));
                }
                $this->quota->record($install, $work['bytes'], $work['rows'], $work['parts']);
            });

            $sessions = [];
            foreach ($new as $part) {
                $characterId = $owners[$part['id']]->id;
                $sessions[$characterId.':'.$part['session']] = [$characterId, $part['session']];
            }
            foreach ($sessions as [$characterId, $session]) {
                IngestSession::dispatch($characterId, $session);
            }
        }

        $byName = [];
        foreach ($parts as $part) {
            $nameKey = WantedParts::name($install->id, $owners[$part['id']]->id) ?? Character::keyFor($part['character']);
            $byName[$nameKey][] = $part['id'];
        }
        foreach ($byName as $nameKey => $ids) {
            PartClaims::add($install, $ids, (string) $nameKey);
        }

        return ['stored' => array_column($parts, 'id'), 'created' => count($new)];
    }
}
