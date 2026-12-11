<?php

namespace App\Actions\Earnings;

use App\Support\MarketHistory;
use Illuminate\Support\Facades\DB;
use stdClass;

class ItemMarketDays
{
    /** How many days back the price series reaches. */
    public const int DAYS = 30;

    /**
     * The median market price of one item on each of the last 30 days: the median, over the markets that priced it that day by
     * the history rule (`MarketHistory`), one for each cell, of each market's median. A day no market priced is left out. Oldest first.
     *
     * Raw select: `percentile_cont` has no builder method.
     *
     * @return array{days: list<array{day: string, copper: int}>, scanned_at: string|null} `scanned_at` is the newest scan of the rows the days read
     */
    public function handle(int $item): array
    {
        $rows = MarketHistory::apply(DB::table('market_price_days as p')->join('markets as m', 'm.id', '=', 'p.market_id'))
            ->where('p.item_id', $item)->where('p.median', '>', 0)
            ->where('p.day', '>=', now('UTC')->subDays(self::DAYS - 1)->toDateString())
            ->selectRaw('p.day::date as day, percentile_cont(0.5) within group (order by p.median) as copper, max(p.scanned_at) as scanned_at')
            ->groupBy('day')->orderBy('day')->get();

        return [
            'days' => array_values(array_map(fn (stdClass $row): array => ['day' => (string) $row->day, 'copper' => (int) round((float) $row->copper)], $rows->all())),
            'scanned_at' => $rows->max('scanned_at'),
        ];
    }
}
