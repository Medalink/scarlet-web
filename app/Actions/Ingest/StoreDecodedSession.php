<?php

namespace App\Actions\Ingest;

use App\Actions\Fights\ReconcileFights;
use App\Models\Part;
use App\Support\Database\PartIds;
use App\Support\DecodedSession;
use App\Support\FactSpans;
use App\Support\FactTable;
use App\Support\SessionRows;
use Illuminate\Support\Facades\DB;

class StoreDecodedSession
{
    public function __construct(
        private readonly ResolveRuleset $rulesets,
        private readonly DeleteSessionFacts $deleteFacts,
        private readonly InsertFactRows $insertRows,
        private readonly UpsertDictionaries $dictionaries,
        private readonly UpsertReferenceFacts $reference,
        private readonly UpsertTalentLayouts $layouts,
        private readonly UpsertCharacterGear $gear,
        private readonly UpsertCharacterStats $stats,
        private readonly SummarizeTalents $talents,
        private readonly SummarizeBaselines $baselines,
        private readonly MarkSessionJoins $joins,
        private readonly CheckSessionPlausibility $plausibility,
        private readonly RebuildCharacterLevels $levels,
        private readonly FlagCompleteLevelMoney $moneyLevels,
        private readonly ResolveDungeonJoins $dungeonJoins,
        private readonly SummarizeCharacter $summaries,
        private readonly SessionRows $sessionRows,
        private readonly MeasureDistance $distance,
        private readonly MarkPartsDecoded $markDecoded,
        private readonly InvalidateReconciles $reconciles,
        private readonly ReconcileFights $fights,
    ) {}

    /**
     * Replace one session's rows with a fresh decode, in one short transaction: delete the session's rows (from the
     * tables its stored row lists, none when it has no stored row, since its fact rows are written with that row),
     * insert the new ones, write the session row and, for a counted session, the dictionaries, judge the character's
     * sessions against each other (`CheckSessionPlausibility`), then bring the character's levels,
     * dungeon runs and summary up to date. The parts the decode read are marked decoded, also when they hold nothing
     * to store, so the sweep does not queue them again; a part whose row is gone by the time the character is locked
     * is dropped instead, so a decode never marks parts it no longer sees. Last, the canonical combat log fights are
     * made to agree with the counted uploads of everyone (`ReconcileFights`), so the lock it takes on all fights is
     * held for as short a time as the transaction allows. A character is locked while this runs, so
     * sessions of one character are stored one at a time. The addon days of the character and of the characters linked
     * to it are marked as not reconciled in the same transaction, since the rows its claims are checked against
     * changed. Safe to run twice.
     *
     * @param  list<string>  $partIds  lower-case hex ids of the parts `$decoded` came from
     * @return array{from: int, until: int}|null epoch seconds the rollups must look at again
     */
    public function handle(int $characterId, int $sessionStart, DecodedSession $decoded, array $partIds): ?array
    {
        $ruleset = $decoded->summary === null ? null : $this->rulesets->handle($characterId, $decoded->summary);

        return DB::transaction(function () use ($characterId, $sessionStart, $decoded, $ruleset, $partIds): ?array {
            if (! DB::table('characters')->where('id', $characterId)->lockForUpdate()->exists()) {
                return null;
            }
            $this->reconciles->handle([$characterId]);

            $stored = $this->sessionRows->stored($characterId, $sessionStart);
            if ($stored !== null) {
                $this->deleteFacts->handle($characterId, $sessionStart, $stored->spans);
            }

            [$written, $spans] = $this->replace($characterId, $sessionStart, $ruleset?->id, $decoded, $stored->namesCounted ?? false);
            $range = $this->union($stored?->range, $written);
            $this->joins->handle($characterId);
            $range = $this->union($range, $this->plausibility->handle($characterId));
            $this->writeLatest($characterId, $sessionStart, $decoded, $partIds);
            $range = $this->union($range, $this->levels->handle($characterId));
            $range = $this->union($range, $this->moneyLevels->handle($characterId));
            if (($stored !== null && $stored->spans->has(FactTable::DungeonRuns)) || $spans?->has(FactTable::DungeonRuns)) {
                $this->dungeonJoins->handle($characterId, $sessionStart);
            }
            $this->summaries->handle($characterId);
            $this->talents->handle($characterId);
            $this->baselines->handle($characterId);
            $this->markDecoded->handle($characterId, $sessionStart, $this->presentParts($characterId, $sessionStart, $partIds));
            $this->fights->handle([$characterId], $sessionStart);

            return $range;
        });
    }

    /**
     * Write the decoded rows, or remove the session row when there is nothing to write.
     *
     * @return array{0: array{from: int, until: int}|null, 1: FactSpans|null} the span of the new session row, and the
     *                                                                        spans of the fact rows just written, null when none were
     */
    private function replace(int $characterId, int $sessionStart, ?int $rulesetId, DecodedSession $decoded, bool $namesCounted): array
    {
        if ($decoded->summary === null || $rulesetId === null) {
            $this->sessionRows->delete($characterId, $sessionStart);

            return [null, null];
        }

        $counted = ($decoded->summary['flags'] ?? []) === [];
        $spans = $this->insertRows->handle($characterId, $sessionStart, $rulesetId, $counted, $decoded);
        $span = $this->sessionRows->write($characterId, $sessionStart, $rulesetId, $counted, $decoded->summary, $spans);
        $this->distance->handle($characterId, $sessionStart, $spans);
        if (! $counted) {
            return [$span, $spans];
        }
        $this->dictionaries->handle($characterId, $decoded, countVotes: ! $namesCounted, sessionStart: $sessionStart);
        $this->reference->handle($characterId, $decoded, $sessionStart);
        $this->layouts->handle($characterId, $decoded, countUpload: ! $namesCounted);

        return [$span, $spans];
    }

    /**
     * Write the gear and stats of a session that still counts once the plausibility pass has run, dated no later than the
     * server received the session's parts (the newest `parts.created_at` of the parts the decode read), which a client clock
     * cannot move and a second decode reads again unchanged. A session the pass flagged writes nothing; rows an earlier
     * counted state wrote stay.
     *
     * @param  list<string>  $partIds
     */
    private function writeLatest(int $characterId, int $sessionStart, DecodedSession $decoded, array $partIds): void
    {
        if (($decoded->gear === [] && $decoded->stats === []) || $partIds === []) {
            return;
        }
        $counted = DB::table('sessions')->where('character_id', $characterId)->where('session_start', $sessionStart)->where('counted', true)->exists();
        $received = PartIds::whereIn(Part::query()->where('character_id', $characterId)->where('session_start', $sessionStart), $partIds)
            ->toBase()->selectRaw('(extract(epoch from max(created_at)) * 1000)::bigint as ms')->value('ms');
        if (! $counted || $received === null) {
            return;
        }

        $this->gear->handle($characterId, $decoded, (int) $received);
        $this->stats->handle($characterId, $decoded, (int) $received);
    }

    /**
     * The ids read for the session whose part rows are still there under the lock: the set the store marks decoded.
     *
     * @param  list<string>  $partIds  lower-case hex ids
     * @return list<string>
     */
    private function presentParts(int $characterId, int $sessionStart, array $partIds): array
    {
        if ($partIds === []) {
            return [];
        }

        $query = Part::query()
            ->where('character_id', $characterId)
            ->where('session_start', $sessionStart)
            ->selectRaw("encode(id, 'hex') as hex");

        /** @var list<string> */
        return PartIds::whereIn($query, $partIds)->toBase()->pluck('hex')->all();
    }

    /**
     * @param  array{from: int, until: int}|null  $a
     * @param  array{from: int, until: int}|null  $b
     * @return array{from: int, until: int}|null
     */
    private function union(?array $a, ?array $b): ?array
    {
        if ($a === null || $b === null) {
            return $a ?? $b;
        }

        return ['from' => min($a['from'], $b['from']), 'until' => max($a['until'], $b['until'])];
    }
}
