<?php

namespace App\Actions\Sales;

use App\Support\RowFile;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * @phpstan-type Staged array{
 *     sales: int,
 *     holdings: int,
 *     summary: array{total: int, attributed: int, unattributed: int, auction_sales: int, vendor_sales: int, unpaid_notices: int},
 *     prices: list<array{item_id: int, copper: int, seen_at: string}>
 * }
 */
class StageCharacterSales
{
    /** The widest value an unsigned integer column of the sales tables keeps (signed 32-bit, as for imported records). */
    private const int MAX_ITEM = 2147483647;

    /**
     * Write the sale and holding rows `scarlet-part sales` made into the staging tables under `$build`, a chunk at a
     * time, and return what the swap needs: how many rows of each kind, the summary's totals and the vendor prices the
     * binary saw. Nothing here touches the character's own rows or takes a lock on the character.
     *
     * @return Staged
     */
    public function handle(string $build, int $characterId, RowFile $rows): array
    {
        $limit = (int) config('scarlet.sales.insert_rows');
        $sales = [];
        $holdings = [];
        $prices = [];
        $summary = null;
        $counts = ['sales' => 0, 'holdings' => 0];
        foreach ($rows as $row) {
            $kind = (string) $row['t'];
            if ($kind === 'sale') {
                $sales[] = [
                    'build' => $build,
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
                    'build' => $build,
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
                DB::table('character_sales_staging')->insert($sales);
                $counts['sales'] += count($sales);
                $sales = [];
            }
            if (count($holdings) >= $limit) {
                DB::table('character_holdings_staging')->insert($holdings);
                $counts['holdings'] += count($holdings);
                $holdings = [];
            }
        }
        if ($sales !== []) {
            DB::table('character_sales_staging')->insert($sales);
            $counts['sales'] += count($sales);
        }
        if ($holdings !== []) {
            DB::table('character_holdings_staging')->insert($holdings);
            $counts['holdings'] += count($holdings);
        }
        if ($summary === null) {
            throw new RuntimeException("scarlet-part sales wrote no summary for character {$characterId}");
        }

        return $counts + ['summary' => $summary, 'prices' => $prices];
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
