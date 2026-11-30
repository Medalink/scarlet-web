<?php

namespace App\Actions\Earnings;

use App\Support\EarningsScope;
use App\Support\EarningsSort;
use App\Support\EarningsSql;
use App\Support\NameKind;
use App\Support\PriceBasis;
use App\Support\PriceBook;
use App\Support\Profession;
use App\Support\RollupRead;
use App\Support\SortDirection;
use Illuminate\Support\Facades\DB;
use stdClass;

class EarningsItems
{
    public function __construct(private readonly RollupRead $read) {}

    /**
     * The items gathered or crafted, one row for each item and profession: its quantity, its value, the worth of the
     * quantity and, for a crafted item, the reagent cost and the profit of the costed crafts, those with a recipe whose
     * reagents all have a value and an item that has one (`cost` and `profit` are null when none is costed). `$profession` narrows to one profession, null lists them all.
     * A search matches the item's name anywhere in it. An item with no value is listed and sorts last by value.
     *
     * Raw SQL: a union of the gathered and the crafted rows over the price book's `unnest`, sorted by a bound key and sign, has no builder form.
     *
     * @return array{total: int, rows: list<array{prof: string, item_id: int, name: string|null, quality: int|null, quantity: int, each: int|null, worth: int|null, cost: int|null, profit: int|null, other_each: int|null, other_worth: int|null, other_cost: int|null, other_profit: int|null}>}
     */
    public function handle(EarningsScope $scope, PriceBook $prices, PriceBasis $basis, ?Profession $profession, string $search, EarningsSort $sort, SortDirection $dir, int $page, int $per, ?int $item = null): array
    {
        /** @var array{total: int, rows: list<array{prof: string, item_id: int, name: string|null, quality: int|null, quantity: int, each: int|null, worth: int|null, cost: int|null, profit: int|null, other_each: int|null, other_worth: int|null, other_cost: int|null, other_profit: int|null}>} */
        return $this->read->kept('earnings-items', [...$scope->inputs(), 'prices' => $prices->key(), 'basis' => $basis->value, 'profession' => $profession?->value, 'q' => $search, 'sort' => $sort->value, 'dir' => $dir->value, 'page' => $page, 'per' => $per, 'item' => $item], fn (): array => $this->read($scope, $prices, $basis, $profession, $search, $sort, $dir, $page, $per, $item));
    }

    /** @return array{total: int, rows: list<array{prof: string, item_id: int, name: string|null, quality: int|null, quantity: int, each: int|null, worth: int|null, cost: int|null, profit: int|null, other_each: int|null, other_worth: int|null, other_cost: int|null, other_profit: int|null}>} */
    private function read(EarningsScope $scope, PriceBook $prices, PriceBasis $basis, ?Profession $profession, string $search, EarningsSort $sort, SortDirection $dir, int $page, int $per, ?int $item): array
    {
        $kind = $profession?->gatherKind();
        $rows = DB::select('with '.EarningsSql::CRAFTED.<<<'SQL'
            ,
            gathered as (
                select g.kind as prof, g.item_id, sum(g.qty)::bigint as qty, sum(g.qty * p.copper)::bigint as worth, sum(g.qty * p.other)::bigint as other_worth,
                       null::bigint as cost, null::bigint as other_cost, null::bigint as profit, null::bigint as other_profit
                from (
                    select i.kind, i.item_id,
            SQL.' '.EarningsSql::GATHER_DAY.<<<'SQL'

                        as day, sum(i.quantity) as qty
                    from gather_items i
            SQL.' '.EarningsSql::PRODUCER.<<<'SQL'

                    where i.counted and i.character_id = any(:chars::bigint[])
                      and (:since::timestamptz is null or (i.at >= :since::timestamptz and coalesce(pr.at, i.at) >= :since::timestamptz))
                      and (:gkind::text is null or i.kind = :gkind::text) and :gather::boolean
                      and (:item::bigint is null or i.item_id = :item::bigint)
                    group by 1, 2, 3
                ) g
                left join
            SQL.' '.EarningsSql::PRICES.<<<'SQL'

                    on p.item_id = g.item_id and p.day = g.day
                group by g.kind, g.item_id
            ),
            made as (
                select c.profession_id::text as prof, c.item_id, sum(c.qty)::bigint as qty, sum(c.worth)::bigint as worth, sum(c.other_worth)::bigint as other_worth,
                       sum(c.cost) filter (where c.costed)::bigint as cost,
                       sum(c.other_cost) filter (where c.other_costed)::bigint as other_cost,
                       sum(c.worth - c.cost) filter (where c.costed)::bigint as profit,
                       sum(c.other_worth - c.other_cost) filter (where c.other_costed)::bigint as other_profit
                from crafted c
                where c.item_id is not null and c.profession_id is not null
                  and (:line::int is null or c.profession_id = :line::int) and :craft::boolean
                  and (:item::bigint is null or c.item_id = :item::bigint)
                group by c.profession_id, c.item_id
            ),
            listed as (
                select u.*, n.name, it.quality,
                       case when u.qty > 0 and u.worth is not null and u.worth > 0 then round(u.worth::numeric / u.qty)::bigint end as each,
                       case when u.qty > 0 and u.other_worth is not null and u.other_worth > 0 then round(u.other_worth::numeric / u.qty)::bigint end as other_each,
                       case when u.worth > 0 and u.other_worth > 0
                            then (case :basis::text when 'now' then u.worth::float8 / u.other_worth else u.other_worth::float8 / u.worth end) - 1 end as change
                from (select * from gathered union all select * from made) u
                left join lateral (
                    select nm.name from names nm where nm.kind = :names and nm.id = u.item_id order by nm.votes desc, nm.name limit 1
                ) n on true
                left join items it on it.item_id = u.item_id
            )
            select l.*, count(*) over () as total
            from listed l
            where :q::text = '' or l.name ilike '%' || :q::text || '%'
            order by
                (case :by::text when 'quantity' then l.qty when 'each' then l.each when 'cost' then l.cost when 'profit' then l.profit when 'worth' then l.worth when 'change' then l.change end) * :sign::int desc nulls last,
                (case when :by::text = 'item' and :dir::text = 'asc' then lower(l.name) end) asc nulls last,
                (case when :by::text = 'item' and :dir::text = 'desc' then lower(l.name) end) desc nulls last,
                l.worth desc nulls last, l.item_id, l.prof
            limit :limit offset :offset
            SQL, [
            ...$scope->bindings(), ...$prices->bindings($basis),
            'gkind' => $kind?->value, 'gather' => $profession === null || $kind !== null ? 'true' : 'false',
            'line' => $profession === null || $kind !== null ? null : $profession->skillLine(),
            'craft' => $profession === null || $kind === null ? 'true' : 'false',
            'names' => NameKind::Item->value, 'item' => $item,
            'q' => str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search),
            'basis' => $basis->value, 'by' => $sort->value, 'dir' => $dir->value, 'sign' => $dir->sign(),
            'limit' => $per, 'offset' => ($page - 1) * $per,
        ]);

        return [
            'total' => $rows === [] ? 0 : (int) $rows[0]->total,
            'rows' => array_values(array_map(fn (stdClass $row): array => [
                'prof' => (string) $row->prof, 'item_id' => (int) $row->item_id, 'name' => $row->name === null ? null : (string) $row->name,
                'quality' => $row->quality === null ? null : (int) $row->quality, 'quantity' => (int) $row->qty,
                'each' => $row->each === null ? null : (int) $row->each, 'worth' => $row->worth === null ? null : (int) $row->worth,
                'cost' => $row->cost === null ? null : (int) $row->cost, 'profit' => $row->profit === null ? null : (int) $row->profit,
                'other_each' => $row->other_each === null ? null : (int) $row->other_each, 'other_worth' => $row->other_worth === null ? null : (int) $row->other_worth,
                'other_cost' => $row->other_cost === null ? null : (int) $row->other_cost, 'other_profit' => $row->other_profit === null ? null : (int) $row->other_profit,
            ], $rows)),
        ];
    }
}
