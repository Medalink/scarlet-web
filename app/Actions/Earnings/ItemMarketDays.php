<?php

namespace App\Actions\Earnings;

use Illuminate\Support\Facades\DB;
use stdClass;

class ItemMarketDays
{
    /** How many days back the price series reaches. */
    public const int DAYS = 30;

    /**
     * The median market price of one item on each of the last 30 days: the median, over the enabled markets that priced it
     * that day, of each market's median. A day no market priced is left out. Oldest first.
     *
     * Raw select: `percentile_cont` has no builder method.
     *
     * @return list<array{day: string, copper: int}>
     */
    public function handle(int $item): array
    {
        $rows = DB::table('market_price_days as p')
            ->join('markets as m', 'm.id', '=', 'p.market_id')
            ->where('m.enabled', true)->where('p.item_id', $item)->where('p.median', '>', 0)
            ->where('p.day', '>=', now('UTC')->subDays(self::DAYS - 1)->toDateString())
            ->selectRaw('p.day::date as day, percentile_cont(0.5) within group (order by p.median) as copper')
            ->groupBy('day')->orderBy('day')->get();

        return array_values(array_map(fn (stdClass $row): array => ['day' => (string) $row->day, 'copper' => (int) round((float) $row->copper)], $rows->all()));
    }
}
