<?php

namespace App\Actions\Sales;

use App\Jobs\RebuildCharacterSales;
use App\Models\Character;
use App\Models\CharacterName;
use App\Models\Part;
use App\Support\PartTool;
use App\Support\SalesInputs;
use App\Support\SalesStatus;
use Generator;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * @phpstan-import-type Staged from StageCharacterSales
 *
 * @phpstan-type Source array{groups: list<string>, newest: string|null, parts: int, digest: int}
 */
class BuildCharacterSales
{
    private const array SALE_COLUMNS = ['character_id', 'item_id', 'units', 'copper', 'via', 'obtained_at', 'sold_at'];

    private const array HOLDING_COLUMNS = ['character_id', 'item_id', 'units', 'obtained_at'];

    public function __construct(private readonly PartTool $tool, private readonly StageCharacterSales $stage) {}

    /**
     * Replace one character's sales, holdings and summary (docs/DESIGN.md, Sales and holdings) with a fresh build from
     * all of its parts of `loot`, `economy`, `imports` and `names`, and fold the vendor asking prices it saw into
     * `vendor_prices`. A character with no part of `loot`, of `economy` or of `names` gets no rows and a `blocked` summary
     * that names the groups it lacks. The parts are read a few sessions at a time and streamed to the binary, which writes
     * the rows to a work file read back a row at a time into the staging tables, under no lock. The vendor prices are
     * saved next, before anything of the character's is replaced, so a failure leaves no summary and the retry saves
     * them again. Then one short transaction takes the character's row lock, the lock a group removal takes, checks that
     * the parts are still the ones the build read, deletes the character's rows, copies the staged rows in with one
     * statement per table and writes the summary. If the parts changed, or the build streamed another number of parts
     * than it counted at its start, nothing is replaced and the job is queued again; if the character is gone, nothing is written. The staged rows are deleted when the build ends however it
     * ends; what a build that died left is deleted by `SweepStagedSales`. A build whose parts are the ones the stored
     * summary was built from does nothing, so running it twice is safe.
     */
    public function handle(int $characterId): void
    {
        if (! DB::table('characters')->where('id', $characterId)->exists()) {
            return;
        }
        $source = $this->source($characterId);
        if ($this->builtFrom($characterId, $source)) {
            return;
        }
        $missing = array_values(array_diff(SalesInputs::GROUPS, $source['groups']));
        if (array_diff(SalesInputs::REQUIRED, $source['groups']) !== []) {
            $this->replace($characterId, $source, $missing, null, null);

            return;
        }

        $build = (string) Str::uuid();
        try {
            $read = 0;
            $staged = $this->staged($build, $characterId, $read, $this->names($characterId));
            if ($staged === null) {
                return;
            }
            if ($read !== $source['parts']) {
                RebuildCharacterSales::dispatch($characterId);

                return;
            }
            $this->keepPrices($staged['prices']);
            $this->replace($characterId, $source, $missing, $build, $staged);
        } finally {
            $this->discard($characterId, $build);
        }
    }

    /**
     * The groups the character has parts of, the time of its newest part of them, how many parts it has of them and
     * the digest of their ids. The aggregates name the digest in raw SQL, which the query builder has no call for.
     *
     * @return Source
     */
    private function source(int $characterId): array
    {
        $parts = Part::query()->where('character_id', $characterId)->whereIn('group_key', SalesInputs::GROUPS);
        $groups = (clone $parts)->distinct()->orderBy('group_key')->pluck('group_key');
        $row = $parts->toBase()
            ->selectRaw('max(parts.created_at) as newest, count(*) as n')
            ->selectRaw(SalesInputs::PARTS_DIGEST.' as digest')
            ->first();

        return [
            'groups' => array_values($groups->map(fn ($group): string => (string) $group)->all()),
            'newest' => $row?->newest === null ? null : (string) $row->newest,
            'parts' => (int) ($row->n ?? 0),
            'digest' => (int) ($row->digest ?? 0),
        ];
    }

    /** @param  Source  $source */
    private function builtFrom(int $characterId, array $source): bool
    {
        $query = DB::table('character_sale_summaries')->where('character_id', $characterId)->where('source_parts', $source['parts'])->where('source_digest', $source['digest']);
        if ($source['newest'] === null) {
            return $query->whereNull('source_at')->exists();
        }

        return $query->where('source_at', $source['newest'])->exists();
    }

    /**
     * The `body` of each part, oldest session first, a few sessions at a time. `$read` counts the parts as they are given.
     *
     * @return Generator<int, string>
     */
    private function bodies(int $characterId, int &$read): Generator
    {
        $starts = Part::query()
            ->where('character_id', $characterId)
            ->whereIn('group_key', SalesInputs::GROUPS)
            ->distinct()
            ->orderBy('session_start')
            ->pluck('session_start');

        foreach ($starts->chunk((int) config('scarlet.sales.sessions_per_read')) as $chunk) {
            $parts = Part::query()
                ->where('character_id', $characterId)
                ->whereIn('group_key', SalesInputs::GROUPS)
                ->whereIn('session_start', $chunk->all())
                ->orderBy('session_start')
                ->orderBy('group_key')
                ->get(['body']);
            foreach ($parts as $part) {
                $read++;
                yield $part->body();
            }
        }
    }

    /**
     * Run the binary over the character's parts and stage its rows, counting the parts streamed in `$read`. Null when the character was deleted meanwhile,
     * which is what makes a staging insert fail on its foreign key; any other failure goes on.
     *
     * @param  list<string>  $names  the names the character is known by
     * @return Staged|null
     */
    private function staged(string $build, int $characterId, int &$read, array $names): ?array
    {
        try {
            return $this->stage->handle($build, $characterId, $this->tool->salesRows($this->bodies($characterId, $read), $names));
        } catch (QueryException $e) {
            if (DB::table('characters')->where('id', $characterId)->exists()) {
                throw $e;
            }

            return null;
        }
    }

    /**
     * The names the character is known by: its current one and the former ones (docs/DESIGN.md, Renames). A part's
     * header names the name it was recorded under and a rename never rewrites the parts, so the parts of a renamed
     * character name more than one of them.
     *
     * @return list<string>
     */
    private function names(int $characterId): array
    {
        $names = array_values(CharacterName::query()->where('character_id', $characterId)->orderBy('id')
            ->pluck('name')->map(fn (mixed $name): string => (string) $name)->all());
        $character = Character::find($characterId);
        if ($character === null) {
            return $names;
        }
        array_unshift($names, $character->name);

        return $names;
    }

    /**
     * @param  Source  $source  what the build read
     * @param  list<string>  $missing
     * @param  Staged|null  $staged  null for a blocked character
     */
    private function replace(int $characterId, array $source, array $missing, ?string $build, ?array $staged): void
    {
        $changed = DB::transaction(function () use ($characterId, $source, $missing, $build, $staged): bool {
            if (! DB::table('characters')->where('id', $characterId)->lockForUpdate()->exists()) {
                return false;
            }
            if ($this->source($characterId) !== $source) {
                return true;
            }
            foreach (SalesInputs::TABLES as $table) {
                DB::table($table)->where('character_id', $characterId)->delete();
            }
            if ($build !== null && $staged !== null) {
                $this->swapIn($characterId, $build, $staged);
            }
            DB::table('character_sale_summaries')->insert([
                'character_id' => $characterId,
                'status' => ($staged === null ? SalesStatus::Blocked : SalesStatus::Built)->value,
                'missing_groups' => json_encode($missing, JSON_THROW_ON_ERROR),
                'built_at' => gmdate('Y-m-d H:i:s').'+00',
                'source_at' => $source['newest'],
                'source_parts' => $source['parts'],
                'source_digest' => $source['digest'],
            ] + ($staged['summary'] ?? $this->blank()));

            return false;
        });

        if ($changed) {
            RebuildCharacterSales::dispatch($characterId);
        }
    }

    /**
     * Copy a build's staged rows into the character's tables, one statement each, and fail when a table got other
     * than the number of rows the build staged (which is what a sweep or a removal that deleted them leaves), so the
     * transaction rolls back and the old rows stay.
     *
     * @param  Staged  $staged
     */
    private function swapIn(int $characterId, string $build, array $staged): void
    {
        $sales = DB::table('character_sales')->insertUsing(
            self::SALE_COLUMNS,
            DB::table('character_sales_staging')->select(self::SALE_COLUMNS)->where('character_id', $characterId)->where('build', $build),
        );
        $holdings = DB::table('character_holdings')->insertUsing(
            self::HOLDING_COLUMNS,
            DB::table('character_holdings_staging')->select(self::HOLDING_COLUMNS)->where('character_id', $characterId)->where('build', $build),
        );
        if ($sales !== $staged['sales'] || $holdings !== $staged['holdings']) {
            throw new RuntimeException("build {$build} of character {$characterId} staged {$staged['sales']} sales and {$staged['holdings']} holdings but found {$sales} and {$holdings}");
        }
    }

    /** Delete what a build staged. */
    private function discard(int $characterId, string $build): void
    {
        foreach (SalesInputs::STAGING as $table) {
            DB::table($table)->where('character_id', $characterId)->where('build', $build)->delete();
        }
    }

    /**
     * Keep the lowest price and the newest time for each item. The upsert's update side compares the stored and the
     * incoming row, which Eloquent has no call for, so it names `least` and `greatest` in an expression without values.
     * The items go in order, so two rebuilds that share items lock them in the same order.
     *
     * @param  array<int, array{item_id: int, copper: int, seen_at: string}>  $prices
     */
    private function keepPrices(array $prices): void
    {
        usort($prices, fn (array $a, array $b): int => $a['item_id'] <=> $b['item_id']);
        foreach (array_chunk($prices, max(1, (int) config('scarlet.sales.insert_rows'))) as $chunk) {
            DB::table('vendor_prices')->upsert($chunk, ['item_id'], [
                'copper' => DB::raw('least(vendor_prices.copper, excluded.copper)'),
                'seen_at' => DB::raw('greatest(vendor_prices.seen_at, excluded.seen_at)'),
            ]);
        }
    }

    /** @return array{total: int, attributed: int, unattributed: int, auction_sales: int, vendor_sales: int, unpaid_notices: int} */
    private function blank(): array
    {
        return ['total' => 0, 'attributed' => 0, 'unattributed' => 0, 'auction_sales' => 0, 'vendor_sales' => 0, 'unpaid_notices' => 0];
    }
}
