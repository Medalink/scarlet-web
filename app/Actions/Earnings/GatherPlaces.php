<?php

namespace App\Actions\Earnings;

use App\Support\EarningsScope;
use App\Support\EarningsSort;
use App\Support\EarningsSql;
use App\Support\GatherKind;
use App\Support\PriceBasis;
use App\Support\PriceBook;
use App\Support\RollupRead;
use Illuminate\Support\Facades\DB;
use stdClass;

class GatherPlaces
{
    /** A place with less time than this has no rate. */
    public const int MIN_SECONDS = 300;

    public function __construct(private readonly RollupRead $read) {}

    /**
     * The places of one gathering kind, or of every kind when `$kind` is null, ranked by gold per hour, worth or hours, a page of `$per`, or, with `$item`, the places
     * that gave that item ranked by what it was worth there an hour; a place of an item with no value is listed with no rate. A place is a map and a heat cell of 100 map units; it is
     * pinned at the mean position of its attempts (`u`, `v`). An item belongs to the place of the attempt that opened its
     * loot window, found by the last counted attempt of the same character and kind within 10 minutes before it.
     *
     * The list is ranked on the basis asked for. Each row also has the worth and rate on the other basis (`other_worth`,
     * `other_rate`) and, for a sort by rate or worth, the place the row would hold in a list ranked on the other one
     * (`other_rank`, counted over every place of the tab).
     *
     * Raw SQL: `lag`, a lateral join on the `(character_id, at)` index, a window over every place and an `unnest` of the price book have no builder methods.
     *
     * @return array{total: int, rows: list<array{kind: string, map: int, name: string|null, cx: int, cy: int, nodes: int, seconds: float, worth: int, rate: float|null, other_worth: int, other_rate: float|null, other_rank: int|null, u: float|null, v: float|null}>}
     */
    public function handle(EarningsScope $scope, PriceBook $prices, PriceBasis $basis, ?GatherKind $kind, EarningsSort $sort, int $page, int $per, ?int $item = null): array
    {
        /** @var array{total: int, rows: list<array{kind: string, map: int, name: string|null, cx: int, cy: int, nodes: int, seconds: float, worth: int, rate: float|null, other_worth: int, other_rate: float|null, other_rank: int|null, u: float|null, v: float|null}>} */
        return $this->read->kept('earnings-places', [...$scope->inputs(), 'prices' => $prices->key(), 'basis' => $basis->value, 'kind' => $kind?->value, 'sort' => $sort->value, 'page' => $page, 'per' => $per, 'item' => $item], fn (): array => $this->read($scope, $prices, $basis, $kind, $sort, $page, $per, $item));
    }

    /** @return array{total: int, rows: list<array{kind: string, map: int, name: string|null, cx: int, cy: int, nodes: int, seconds: float, worth: int, rate: float|null, other_worth: int, other_rate: float|null, other_rank: int|null, u: float|null, v: float|null}>} */
    private function read(EarningsScope $scope, PriceBook $prices, PriceBasis $basis, ?GatherKind $kind, EarningsSort $sort, int $page, int $per, ?int $item): array
    {
        $rows = DB::select('with '.EarningsSql::ATTEMPTS.<<<'SQL'
            ,
            places as (
                select kind, map, cx, cy, count(*) as nodes, sum(t) as seconds, avg(u) as u, avg(v) as v
                from attempts
                where (:kind::text is null or kind = :kind::text) and map is not null and cx is not null and cy is not null
                group by kind, map, cx, cy
            ),
            found as (
                select g.kind, g.map, g.cx, g.cy, sum(g.qty * p.copper) as worth, sum(g.qty * p.other) as other_worth, sum(g.hauls) as hauls
                from (
                    select i.kind, pr.map, pr.cx, pr.cy, i.item_id,
            SQL.' '.EarningsSql::GATHER_DAY.<<<'SQL'

                        as day, sum(i.quantity) as qty, count(*) as hauls
                    from gather_items i
            SQL.' '.EarningsSql::PRODUCER.<<<'SQL'

                    where i.counted and (:kind::text is null or i.kind = :kind::text) and i.source_id is not null and i.character_id = any(:chars::bigint[])
                      and (:since::timestamptz is null or (i.at >= :since::timestamptz and pr.at >= :since::timestamptz))
                      and (:item::bigint is null or i.item_id = :item::bigint) and pr.map is not null
                    group by 1, 2, 3, 4, 5, 6
                ) g
                left join
            SQL.' '.EarningsSql::PRICES.<<<'SQL'

                    on p.item_id = g.item_id and p.day = g.day
                group by g.kind, g.map, g.cx, g.cy
            ),
            ranked as (
                select pl.*, coalesce(f.worth, 0)::bigint as worth, coalesce(f.other_worth, 0)::bigint as other_worth,
                       case when pl.seconds >= :min and (:item::bigint is null or f.worth is not null) then coalesce(f.worth, 0) / (pl.seconds / 3600.0) end as rate,
                       case when pl.seconds >= :min and (:item::bigint is null or f.other_worth is not null) then coalesce(f.other_worth, 0) / (pl.seconds / 3600.0) end as other_rate
                from places pl
                left join found f on f.kind = pl.kind and f.map = pl.map and f.cx = pl.cx and f.cy = pl.cy
                where :item::bigint is null or f.hauls is not null
            )
            select r.kind, r.map, r.cx, r.cy, r.nodes, r.seconds, r.worth, r.rate, r.other_worth, r.other_rate, r.u, r.v, mr.name, count(*) over () as total,
                   case when :sort::text in ('rate', 'worth') then row_number() over (
                       order by case :sort::text when 'worth' then r.other_worth else r.other_rate end desc nulls last, r.other_worth desc, r.kind, r.map, r.cx, r.cy
                   ) end as other_rank
            from ranked r
            left join map_rects mr on mr.ui_map_id = r.map
            order by case :sort::text when 'worth' then r.worth when 'hours' then r.seconds else r.rate end desc nulls last, r.worth desc, r.kind, r.map, r.cx, r.cy
            limit :limit offset :offset
            SQL, [
            ...$scope->bindings(),
            ...$prices->itemBindings($basis),
            'kind' => $kind?->value, 'item' => $item, 'min' => self::MIN_SECONDS, 'sort' => $sort->value,
            'limit' => $per, 'offset' => ($page - 1) * $per,
        ]);

        return [
            'total' => $rows === [] ? 0 : (int) $rows[0]->total,
            'rows' => array_values(array_map(fn (stdClass $row): array => [
                'kind' => (string) $row->kind, 'map' => (int) $row->map, 'name' => $row->name === null ? null : (string) $row->name, 'cx' => (int) $row->cx, 'cy' => (int) $row->cy,
                'nodes' => (int) $row->nodes, 'seconds' => (float) $row->seconds, 'worth' => (int) $row->worth,
                'rate' => $row->rate === null ? null : (float) $row->rate,
                'other_worth' => (int) $row->other_worth, 'other_rate' => $row->other_rate === null ? null : (float) $row->other_rate,
                'other_rank' => $row->other_rank === null ? null : (int) $row->other_rank,
                'u' => $row->u === null ? null : (float) $row->u, 'v' => $row->v === null ? null : (float) $row->v,
            ], $rows)),
        ];
    }
}
