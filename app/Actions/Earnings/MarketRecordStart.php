<?php

namespace App\Actions\Earnings;

use Illuminate\Support\Facades\DB;

class MarketRecordStart
{
    /**
     * The first UTC day any enabled market has a price for (`YYYY-MM-DD`), null with none: where the market record
     * starts, and so the earliest day a day value can come from a market (docs/DESIGN.md, Imported market prices).
     */
    public function handle(): ?string
    {
        $day = DB::table('market_price_days as p')
            ->join('markets as m', 'm.id', '=', 'p.market_id')
            ->where('m.enabled', true)
            ->min('p.day');

        return $day === null ? null : substr((string) $day, 0, 10);
    }
}
