<?php

namespace App\Actions\Public;

use Illuminate\Support\Facades\DB;

/** When the newest AHledger price `ItemMarketPrices` could show for an item was scanned: a probe that moves with every price it would change. */
class ItemMarketScan
{
    /** Null when `ItemMarketPrices` would show no price. */
    public function handle(int $itemId): ?string
    {
        $scanned = DB::table('market_price_days as p')
            ->join('markets as m', 'm.id', '=', 'p.market_id')
            ->where('p.item_id', $itemId)
            ->where('m.enabled', true)
            ->where('p.day', '>=', now()->subDays(ItemMarketPrices::FRESH_DAYS)->toDateString())
            ->max('p.scanned_at');

        return $scanned === null ? null : (string) $scanned;
    }
}
