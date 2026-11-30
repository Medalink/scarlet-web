<?php

namespace App\Actions\Sales;

use App\Jobs\RebuildCharacterSales;
use App\Models\Part;
use App\Support\PartTool;
use App\Support\RowFile;
use App\Support\SalesInputs;
use App\Support\SalesStatus;
use Generator;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class BuildCharacterSales
{
    /** The widest value an unsigned integer column of the sales tables keeps (signed 32-bit, as for imported records). */
    private const int MAX_ITEM = 2147483647;

    public function __construct(private readonly PartTool $tool) {}

    /**
     * Replace one character's sales, holdings and summary (docs/DESIGN.md, Sales and holdings) with a fresh build from
     * all of its parts of `loot`, `economy`, `imports` and `names`, and fold the vendor asking prices it saw into
     * `vendor_prices`. A character with no part of `loot`, of `economy` or of `names` gets no rows and a `blocked` summary
     * that names the groups it lacks. The parts are read a few sessions at a time and streamed to the binary, which writes
     * the rows to a work file read back a row at a time. The rows and the vendor prices are written in one transaction
     * under the character's row lock, the lock a group removal takes, and only when the parts are still the ones the
     * build read; if they changed, nothing is written and the job is queued again. The prices go in the transaction that
     * writes the summary, so a failure rolls both back and the retry writes both. A build whose parts are the ones the
     * stored summary was built from does nothing, so running it twice is safe.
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
            $this->replace($characterId, $source, $missing, null);

            return;
        }

        $this->replace($characterId, $source, $missing, $this->tool->salesRows($this->bodies($characterId)));
    }

    /**
     * The groups the character has parts of, the time of its newest part of them and how many parts it has of them.
     *
     * @return array{groups: list<string>, newest: string|null, parts: int}
     */
    private function source(int $characterId): array
    {
        $parts = Part::query()->where('character_id', $characterId)->whereIn('group_key', SalesInputs::GROUPS);
        $groups = (clone $parts)->distinct()->orderBy('group_key')->pluck('group_key');
        $newest = $parts->max('created_at');

        return ['groups' => array_values($groups->map(fn ($group): string => (string) $group)->all()), 'newest' => $newest === null ? null : (string) $newest, 'parts' => $parts->count()];
    }

    /** @param  array{groups: list<string>, newest: string|null, parts: int}  $source */
    private function builtFrom(int $characterId, array $source): bool
    {
        $query = DB::table('character_sale_summaries')->where('character_id', $characterId)->where('source_parts', $source['parts']);
        if ($source['newest'] === null) {
            return $query->whereNull('source_at')->exists();
        }

        return $query->where('source_at', $source['newest'])->exists();
    }

    /**
     * The `body` of each part, oldest session first, a few sessions at a time.
     *
     * @return Generator<int, string>
     */
    private function bodies(int $characterId): Generator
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
                yield $part->body();
            }
        }
    }

    /**
     * @param  array{groups: list<string>, newest: string|null, parts: int}  $source  what the build read
     * @param  list<string>  $missing
     * @param  RowFile|null  $rows  null for a blocked character
     */
    private function replace(int $characterId, array $source, array $missing, ?RowFile $rows): void
    {
        $changed = DB::transaction(function () use ($characterId, $source, $missing, $rows): bool {
            if (! DB::table('characters')->where('id', $characterId)->lockForUpdate()->exists()) {
                return false;
            }
            if ($this->source($characterId) !== $source) {
                return true;
            }
            foreach (SalesInputs::TABLES as $table) {
                DB::table($table)->where('character_id', $characterId)->delete();
            }
            $prices = [];
            $summary = $rows === null ? $this->blank() : $this->store($characterId, $rows, $prices);
            $this->keepPrices($prices);
            DB::table('character_sale_summaries')->insert([
                'character_id' => $characterId,
                'status' => ($rows === null ? SalesStatus::Blocked : SalesStatus::Built)->value,
                'missing_groups' => json_encode($missing, JSON_THROW_ON_ERROR),
                'built_at' => gmdate('Y-m-d H:i:s').'+00',
                'source_at' => $source['newest'],
                'source_parts' => $source['parts'],
            ] + $summary);

            return false;
        });

        if ($changed) {
            RebuildCharacterSales::dispatch($characterId);
        }
    }

    /**
     * Insert the sale and holding rows a chunk at a time, collect the vendor prices and return the summary's totals.
     *
     * @param  array<int, array{item_id: int, copper: int, seen_at: string}>  $prices
     * @return array{total: int, attributed: int, unattributed: int, auction_sales: int, vendor_sales: int, unpaid_notices: int}
     */
    private function store(int $characterId, RowFile $rows, array &$prices): array
    {
        $limit = (int) config('scarlet.sales.insert_rows');
        $sales = [];
        $holdings = [];
        $summary = null;
        foreach ($rows as $row) {
            $kind = (string) $row['t'];
            if ($kind === 'sale') {
                $sales[] = [
                    'character_id' => $characterId,
                    'item_id' => self::item((int) $row['item_id']),
                    'units' => max(0, (int) $row['units']),
                    'copper' => (int) $row['copper'],
                    'via' => (string) $row['via'],
                    'obtained_at' => self::stamp((int) $row['obtained_at']),
                    'sold_at' => self::stamp((int) $row['sold_at']),
                ];
            }
            if ($kind === 'holding') {
                $holdings[] = [
                    'character_id' => $characterId,
                    'item_id' => self::item((int) $row['item_id']),
                    'units' => max(0, (int) $row['units']),
                    'obtained_at' => self::stamp((int) $row['obtained_at']),
                ];
            }
            if ($kind === 'vendor_price') {
                $prices[] = ['item_id' => self::item((int) $row['item_id']), 'copper' => (int) $row['copper'], 'seen_at' => self::stamp((int) $row['at'])];
            }
            if ($kind === 'sales_summary') {
                $summary = [
                    'total' => (int) $row['total'],
                    'attributed' => (int) $row['attributed'],
                    'unattributed' => (int) $row['unattributed'],
                    'auction_sales' => (int) $row['auction_sales'],
                    'vendor_sales' => (int) $row['vendor_sales'],
                    'unpaid_notices' => (int) $row['unpaid_notices'],
                ];
            }
            if (count($sales) >= $limit) {
                DB::table('character_sales')->insert($sales);
                $sales = [];
            }
            if (count($holdings) >= $limit) {
                DB::table('character_holdings')->insert($holdings);
                $holdings = [];
            }
        }
        if ($sales !== []) {
            DB::table('character_sales')->insert($sales);
        }
        if ($holdings !== []) {
            DB::table('character_holdings')->insert($holdings);
        }
        if ($summary === null) {
            throw new RuntimeException("scarlet-part sales wrote no summary for character {$characterId}");
        }

        return $summary;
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

    private static function item(int $id): int
    {
        return max(0, min($id, self::MAX_ITEM));
    }

    /** An instant in epoch milliseconds as a UTC timestamp with milliseconds. */
    private static function stamp(int $ms): string
    {
        $ms = max(0, $ms);

        return gmdate('Y-m-d H:i:s', intdiv($ms, 1000)).sprintf('.%03d', $ms % 1000).'+00';
    }
}
