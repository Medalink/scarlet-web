<?php

namespace App\Actions\Prices;

use App\Models\Market;
use App\Models\MarketSource;
use Illuminate\Support\Facades\DB;

class RollAuctionMedians
{
    private const int WEEK_DAYS = 7;

    private const int MONTH_DAYS = 30;

    /**
     * Sets the 7 and 30 day medians of each Blizzard market's rows of yesterday and today (UTC) from the market's own
     * daily medians: the median of the item's day medians over the 7 or 30 days that end on the row's day. An item's
     * first day has only its own median, which is then the answer. Yesterday is rolled again because its last scan came
     * after the previous night's run. Raw SQL, for `percentile_cont` over a group and the join in one statement.
     *
     * @return int how many rows were set
     */
    public function handle(): int
    {
        $rows = 0;
        foreach (Market::query()->where('source', MarketSource::Battlenet->value)->pluck('id') as $market) {
            foreach ([now('UTC')->subDay()->toDateString(), now('UTC')->toDateString()] as $day) {
                $rows += DB::affectingStatement(
                    'update market_price_days p set median_7d = r.week, median_30d = r.month from ('
                    .'select item_id, round(percentile_cont(0.5) within group (order by median) filter (where day > ?::date - ?::int))::bigint as week, '
                    .'round(percentile_cont(0.5) within group (order by median))::bigint as month '
                    .'from market_price_days where market_id = ? and day > ?::date - ?::int and day <= ?::date group by item_id'
                    .') r where p.market_id = ? and p.day = ?::date and p.item_id = r.item_id',
                    [$day, self::WEEK_DAYS, $market, $day, self::MONTH_DAYS, $day, $market, $day],
                );
            }
        }

        return $rows;
    }
}
