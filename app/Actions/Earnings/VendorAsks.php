<?php

namespace App\Actions\Earnings;

use Illuminate\Support\Facades\DB;

class VendorAsks
{
    /**
     * The lowest copper a vendor asked for one unit of each of `$ids` that `vendor_prices` has a row for
     * (docs/DESIGN.md, Sales and holdings). An item no vendor was seen to sell is left out.
     *
     * @param  list<int>  $ids
     * @return array<int, int>
     */
    public function handle(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $asks = [];
        foreach (DB::table('vendor_prices')->whereIn('item_id', array_values(array_unique($ids)))->get(['item_id', 'copper']) as $row) {
            $asks[(int) $row->item_id] = (int) $row->copper;
        }

        return $asks;
    }
}
