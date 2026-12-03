<?php

namespace App\Actions\Earnings;

use App\Support\MarketHistory;
use Illuminate\Support\Facades\DB;

class MarketRecordStart
{
    /**
     * The first UTC day a market has a price for by the history rule (`MarketHistory`) (`YYYY-MM-DD`), null with none:
     * where the market record starts, and so the earliest day a day value can come from a market (docs/DESIGN.md,
     * Imported market prices). The first day of the markets that answer some day is the rule's first day, since every
     * day one of them has is answered by one of them, so the price table is read with a plain filter on its market.
     */
    public function handle(): ?string
    {
        $markets = MarketHistory::markets();
        $day = $markets === [] ? null : DB::table('market_price_days')->whereIn('market_id', $markets)->min('day');

        return $day === null ? null : substr((string) $day, 0, 10);
    }
}
