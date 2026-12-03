<?php

namespace App\Actions\Market;

use App\Models\MarketSource;
use Illuminate\Support\Facades\DB;

class MarketVolumes
{
    /** A market's newest row older than this is left out. */
    private const int FRESH_DAYS = 7;

    private const int CHUNK = 5000;

    /**
     * Units sold a day times ten for each of `$ids` that has a figure, summed over each pulled AHledger market's newest
     * row of the week that has one, whichever source prices the cell (the figure `ShowInstallMarket` signs): only
     * AHledger counts sales, so callers credit it beside these. An item with no figure is left out: its volume is
     * unknown, not none. Raw select: `distinct on` has no builder method.
     *
     * @param  list<int>  $ids
     * @return array<int, int>
     */
    public function handle(array $ids): array
    {
        $sold = [];
        foreach (array_chunk(array_values(array_unique($ids)), self::CHUNK) as $chunk) {
            $newest = DB::table('market_price_days as p')->join('markets as m', 'm.id', '=', 'p.market_id')
                ->selectRaw('distinct on (p.market_id, p.item_id) p.item_id, p.sold_x10')
                ->where('m.source', MarketSource::Ahledger->value)->where('m.pulled', true)->whereNotNull('p.sold_x10')->whereIn('p.item_id', $chunk)
                ->where('p.day', '>=', now('UTC')->subDays(self::FRESH_DAYS)->toDateString())
                ->orderBy('p.market_id')->orderBy('p.item_id')->orderByDesc('p.day');
            foreach (DB::query()->fromSub($newest, 'n')->selectRaw('item_id, sum(sold_x10) as sold')->groupBy('item_id')->get() as $row) {
                $sold[(int) $row->item_id] = (int) $row->sold;
            }
        }

        return $sold;
    }
}
