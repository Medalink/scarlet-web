<?php

namespace App\Actions\Earnings;

use App\Actions\Public\ItemValues;
use App\Support\ItemValueRule;
use App\Support\MarketHistory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ItemDayValues
{
    /** The market row of a day that counts is the newest one this many days back or less, as in `ItemValues`. */
    private const int FRESH_DAYS = 7;

    public function __construct(private readonly ItemValues $today, private readonly FirstMarketDays $firstDays) {}

    /**
     * What each item was worth on each UTC day, its day value (docs/DESIGN.md, Your professions): the value rule as it
     * stood on that day. The market part is, for each market cell, the newest row of the 7 days up to the day `E`
     * that the history rule gives the cell (`MarketHistory`: the enabled market's rows of a day it has, else the cell's
     * AHledger rows), its 7 day median or else its median, and the median over the cells. `E` is the day, or the item's first
     * day on record when that is later, so what was made before the record starts takes the first price on record.
     * Today and later days are today's value. A pair with no value is left out.
     *
     * @param  list<array{int, string}>  $pairs  item id and UTC day (`YYYY-MM-DD`)
     * @return array<int, array<string, array{copper: int, from: string}>> by item id, then day
     */
    public function handle(array $pairs): array
    {
        $today = Carbon::now('UTC')->toDateString();
        $past = [];
        $current = [];
        foreach ($pairs as [$item, $day]) {
            if ($day >= $today) {
                $current[$item][$day] = true;

                continue;
            }
            $past[$item][$day] = true;
        }
        $items = array_values(array_unique([...array_keys($past), ...array_keys($current)]));
        $market = $this->market($past);
        $rows = $items === [] ? collect() : DB::table('items')->whereIn('item_id', $items)->get(['item_id', 'sell_price', 'bind_type', 'quality'])->keyBy('item_id');
        $now = $current === [] ? [] : $this->today->handle(array_keys($current))['values'];

        $out = [];
        foreach ($past as $item => $days) {
            $row = $rows->get($item);
            foreach (array_keys($days) as $day) {
                $value = ItemValueRule::value($market[$item][$day] ?? null, $row === null ? null : (array) $row);
                if ($value !== null) {
                    $out[$item][$day] = $value;
                }
            }
        }
        foreach ($current as $item => $days) {
            foreach (array_keys($days) as $day) {
                if (isset($now[$item])) {
                    $out[$item][$day] = $now[$item];
                }
            }
        }

        return $out;
    }

    /**
     * The market price of each item and day, in copper. Raw SQL for the same reason as `ItemValues`: `percentile_cont`
     * and a lateral join of the newest row of each cell have no builder methods. One query takes every pair, so the
     * cost does not grow with the number of days; the values are bindings.
     *
     * @param  array<int, array<string, true>>  $past
     * @return array<int, array<string, int>>
     */
    private function market(array $past): array
    {
        if ($past === []) {
            return [];
        }
        $first = $this->firstDays->handle(array_keys($past));
        $ids = [];
        $days = [];
        $ends = [];
        foreach ($past as $item => $itemDays) {
            foreach (array_keys($itemDays) as $day) {
                $ids[] = $item;
                $days[] = $day;
                $ends[] = max($day, $first[$item] ?? $day);
            }
        }
        $rows = DB::select(
            'select e.item_id, e.day, percentile_cont(0.5) within group (order by x.price) as copper
            from unnest(?::bigint[], ?::date[], ?::date[]) as e(item_id, day, at)
            cross join (select distinct ruleset, faction, region from markets) c
            cross join lateral (
                select case when p.median_7d > 0 then p.median_7d else p.median end as price
                from market_price_days p
                join markets m on m.id = p.market_id
                where m.ruleset = c.ruleset and m.faction = c.faction and m.region = c.region
                    and p.item_id = e.item_id and p.day between e.at - ?::int and e.at
                    and '.MarketHistory::CONDITION.'
                order by p.day desc
                limit 1
            ) x
            group by e.item_id, e.day',
            ['{'.implode(',', $ids).'}', '{'.implode(',', $days).'}', '{'.implode(',', $ends).'}', self::FRESH_DAYS, ...MarketHistory::bindings()],
        );

        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row->item_id][substr((string) $row->day, 0, 10)] = (int) round((float) $row->copper);
        }

        return $out;
    }
}
