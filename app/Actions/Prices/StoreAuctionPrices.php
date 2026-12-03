<?php

namespace App\Actions\Prices;

use App\Models\Market;
use App\Support\Battlenet\AuctionBook;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class StoreAuctionPrices
{
    private const int UPSERT_ROWS = 1000;

    /**
     * Folds one scan of a Blizzard market into its day's rows (docs/DESIGN.md, Auctions): the lowest unit price, the
     * median unit price and the units for sale of each item, with the day's lowest price kept. A day's 7 and 30 day
     * medians are not touched by a scan: a day's first row starts from the last day's rolled values, else from its own
     * median, and `auctions:roll` sets them at night. The rows, the day the market now has (`bnet_market_days`, which the history readers
     * ask) and the market's scan time are stored in one transaction.
     */
    public function handle(Market $market, AuctionBook $book, CarbonImmutable $scannedAt): void
    {
        $day = $scannedAt->utc()->toDateString();
        $at = $scannedAt->utc()->toIso8601String();
        $rolled = $this->rolled($market, $day);

        DB::transaction(function () use ($market, $book, $scannedAt, $day, $at, $rolled): void {
            foreach (array_chunk($book->rows(), self::UPSERT_ROWS) as $chunk) {
                DB::table('market_price_days')->upsert(
                    array_map(fn (array $row): array => [
                        'day' => $day,
                        'market_id' => $market->id,
                        'item_id' => $row['item_id'],
                        'scanned_at' => $at,
                        'low' => $row['min_buyout'],
                        'min_buyout' => $row['min_buyout'],
                        'median' => $row['median'],
                        'median_7d' => $rolled[$row['item_id']]['median_7d'] ?? $row['median'],
                        'median_30d' => $rolled[$row['item_id']]['median_30d'] ?? $row['median'],
                        'quantity' => $row['quantity'],
                    ], $chunk),
                    ['market_id', 'item_id', 'day'],
                    ['low' => DB::raw('least(market_price_days.low, excluded.low)'), 'scanned_at', 'min_buyout', 'median', 'quantity'],
                );
            }
            DB::table('bnet_market_days')->insertOrIgnore(['market_id' => $market->id, 'day' => $day]);
            $market->scanned_at = Carbon::instance($scannedAt);
            $market->save();
        });
    }

    /** @return array<int, array{median_7d: int|null, median_30d: int|null}> the rolled medians of the market's last day before `$day`, by item */
    private function rolled(Market $market, string $day): array
    {
        $previous = DB::table('market_price_days')->where('market_id', $market->id)->where('day', '<', $day)->max('day');
        if ($previous === null) {
            return [];
        }
        $rolled = [];
        foreach (DB::table('market_price_days')->where('market_id', $market->id)->where('day', $previous)->get(['item_id', 'median_7d', 'median_30d']) as $row) {
            $rolled[(int) $row->item_id] = [
                'median_7d' => $row->median_7d === null ? null : (int) $row->median_7d,
                'median_30d' => $row->median_30d === null ? null : (int) $row->median_30d,
            ];
        }

        return $rolled;
    }
}
