<?php

namespace App\Actions\Earnings;

use App\Support\EarningsScope;
use App\Support\EarningsSort;
use App\Support\EarningsSql;
use App\Support\GatherKind;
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
     * Raw SQL: `lag`, a lateral join on the `(character_id, at)` index and an `unnest` of the price book have no builder methods.
     *
     * @return array{total: int, rows: list<array{kind: string, map: int, name: string|null, cx: int, cy: int, nodes: int, seconds: float, worth: int, rate: float|null, u: float|null, v: float|null}>}
     */
    public function handle(EarningsScope $scope, PriceBook $prices, ?GatherKind $kind, EarningsSort $sort, int $page, int $per, ?int $item = null): array
    {
        /** @var array{total: int, rows: list<array{kind: string, map: int, name: string|null, cx: int, cy: int, nodes: int, seconds: float, worth: int, rate: float|null, u: float|null, v: float|null}>} */
        return $this->read->kept('earnings-places', [...$scope->inputs(), 'prices' => $prices->key(), 'kind' => $kind?->value, 'sort' => $sort->value, 'page' => $page, 'per' => $per, 'item' => $item], fn (): array => $this->read($scope, $prices, $kind, $sort, $page, $per, $item));
    }

    /** @return array{total: int, rows: list<array{kind: string, map: int, name: string|null, cx: int, cy: int, nodes: int, seconds: float, worth: int, rate: float|null, u: float|null, v: float|null}>} */
    private function read(EarningsScope $scope, PriceBook $prices, ?GatherKind $kind, EarningsSort $sort, int $page, int $per, ?int $item): array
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
                select i.kind, pr.map, pr.cx, pr.cy, sum(i.quantity * p.copper) as worth, count(*) as hauls
                from gather_items i
                left join unnest(:ids::bigint[], :copper::bigint[]) as p(item_id, copper) on p.item_id = i.item_id
            SQL.' '.EarningsSql::PRODUCER.<<<'SQL'

                where i.counted and (:kind::text is null or i.kind = :kind::text) and i.source_id is not null and i.character_id = any(:chars::bigint[])
                  and (:since::timestamptz is null or (i.at >= :since::timestamptz and pr.at >= :since::timestamptz))
                  and (:item::bigint is null or i.item_id = :item::bigint) and pr.map is not null
                group by i.kind, pr.map, pr.cx, pr.cy
            ),
            ranked as (
                select pl.*, coalesce(f.worth, 0)::bigint as worth,
                       case when pl.seconds >= :min and (:item::bigint is null or f.worth is not null) then coalesce(f.worth, 0) / (pl.seconds / 3600.0) end as rate
                from places pl
                left join found f on f.kind = pl.kind and f.map = pl.map and f.cx = pl.cx and f.cy = pl.cy
                where :item::bigint is null or f.hauls is not null
            )
            select r.kind, r.map, r.cx, r.cy, r.nodes, r.seconds, r.worth, r.rate, r.u, r.v, mr.name, count(*) over () as total
            from ranked r
            left join map_rects mr on mr.ui_map_id = r.map
            order by case :sort::text when 'worth' then r.worth when 'hours' then r.seconds else r.rate end desc nulls last, r.worth desc, r.kind, r.map, r.cx, r.cy
            limit :limit offset :offset
            SQL, [
            ...$scope->bindings(),
            'ids' => $prices->bindings()['ids'], 'copper' => $prices->bindings()['copper'],
            'kind' => $kind?->value, 'item' => $item, 'min' => self::MIN_SECONDS, 'sort' => $sort->value,
            'limit' => $per, 'offset' => ($page - 1) * $per,
        ]);

        return [
            'total' => $rows === [] ? 0 : (int) $rows[0]->total,
            'rows' => array_values(array_map(fn (stdClass $row): array => [
                'kind' => (string) $row->kind, 'map' => (int) $row->map, 'name' => $row->name === null ? null : (string) $row->name, 'cx' => (int) $row->cx, 'cy' => (int) $row->cy,
                'nodes' => (int) $row->nodes, 'seconds' => (float) $row->seconds, 'worth' => (int) $row->worth,
                'rate' => $row->rate === null ? null : (float) $row->rate,
                'u' => $row->u === null ? null : (float) $row->u, 'v' => $row->v === null ? null : (float) $row->v,
            ], $rows)),
        ];
    }
}
