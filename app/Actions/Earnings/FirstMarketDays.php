<?php

namespace App\Actions\Earnings;

use Illuminate\Support\Facades\DB;

class FirstMarketDays
{
    /**
     * The first UTC day an enabled market priced each of the items (`YYYY-MM-DD`), the first price on record. An item no
     * market has priced is left out.
     *
     * @param  list<int>  $ids
     * @return array<int, string>
     */
    public function handle(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $rows = DB::table('market_price_days as p')
            ->join('markets as m', 'm.id', '=', 'p.market_id')
            ->where('m.enabled', true)
            ->whereIn('p.item_id', array_values(array_unique($ids)))
            ->groupBy('p.item_id')
            ->selectRaw('p.item_id, min(p.day) as first')
            ->get();

        $first = [];
        foreach ($rows as $row) {
            $first[(int) $row->item_id] = substr((string) $row->first, 0, 10);
        }

        return $first;
    }
}
