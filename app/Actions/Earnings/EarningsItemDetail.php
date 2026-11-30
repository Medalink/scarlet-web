<?php

namespace App\Actions\Earnings;

use App\Support\EarningsScope;
use App\Support\EarningsSql;
use App\Support\NameKind;
use App\Support\PriceBasis;
use App\Support\PriceBook;
use App\Support\Profession;
use App\Support\RollupRead;
use Illuminate\Support\Facades\DB;
use stdClass;

class EarningsItemDetail
{
    public function __construct(private readonly RollupRead $read) {}

    /**
     * One item of the page in detail: its name and quality, how many each character gathered and crafted of it in the
     * tab with the worth, and the reagents of every costed craft of it in the tab, scope and period, each with the
     * quantity those crafts used, its value and its cost. `$profession` is the open tab, null for All.
     *
     * @return array{name: string|null, quality: int|null, characters: list<array{character_id: int, quantity: int, worth: int|null, other_worth: int|null}>, reagents: list<array{item_id: int, name: string|null, quantity: int, each: int|null, other_each: int|null, from: string|null, cost: int|null, other_cost: int|null}>}
     */
    public function handle(EarningsScope $scope, PriceBook $prices, PriceBasis $basis, int $item, ?Profession $profession): array
    {
        /** @var array{name: string|null, quality: int|null, characters: list<array{character_id: int, quantity: int, worth: int|null, other_worth: int|null}>, reagents: list<array{item_id: int, name: string|null, quantity: int, each: int|null, other_each: int|null, from: string|null, cost: int|null, other_cost: int|null}>} */
        return $this->read->kept('earnings-item', [...$scope->inputs(), 'prices' => $prices->key(), 'basis' => $basis->value, 'item' => $item, 'profession' => $profession?->value], function () use ($scope, $prices, $basis, $item, $profession): array {
            $row = DB::table('items')->where('item_id', $item)->first(['quality']);

            return [
                'name' => $this->name($item),
                'quality' => $row === null || $row->quality === null ? null : (int) $row->quality,
                'characters' => $this->characters($scope, $prices, $basis, $item, $profession),
                'reagents' => $this->reagents($scope, $prices, $basis, $item, $profession),
            ];
        });
    }

    private function name(int $item): ?string
    {
        $name = DB::table('names')->where('kind', NameKind::Item->value)->where('id', $item)->orderByDesc('votes')->orderBy('name')->value('name');

        return $name === null ? null : (string) $name;
    }

    /**
     * The characters' units of the item in the tab: gathered units of the tab's kind and crafted units of its skill line,
     * both on the All tab, with what they are worth on the basis asked for and on the other one, each unit at the value of
     * the day it was gathered or crafted. A character's worth is null when none of its units has a value.
     *
     * Raw SQL: the attempt that produced a gathered item is a lateral join the builder cannot express.
     *
     * @return list<array{character_id: int, quantity: int, worth: int|null, other_worth: int|null}>
     */
    private function characters(EarningsScope $scope, PriceBook $prices, PriceBasis $basis, int $item, ?Profession $profession): array
    {
        $kind = $profession?->gatherKind();
        $gathered = $profession === null || $kind !== null ? DB::select(<<<'SQL'
            select g.character_id, sum(g.qty) as quantity, sum(g.qty * p.copper) as worth, sum(g.qty * p.other) as other_worth
            from (
                select i.character_id,
            SQL.' '.EarningsSql::GATHER_DAY.<<<'SQL'

                    as day, sum(i.quantity) as qty
                from gather_items i
            SQL.' '.EarningsSql::PRODUCER.<<<'SQL'

                where i.counted and i.item_id = :item and i.character_id = any(:chars::bigint[])
                  and (:gkind::text is null or i.kind = :gkind::text)
                  and (:since::timestamptz is null or (i.at >= :since::timestamptz and coalesce(pr.at, i.at) >= :since::timestamptz))
                group by 1, 2
            ) g
            left join
            SQL.' '.EarningsSql::PRICES.<<<'SQL'

                on p.item_id = :item and p.day = g.day
            group by g.character_id
            SQL, [...$scope->bindings(), ...$prices->itemBindings($basis), 'item' => $item, 'gkind' => $kind?->value]) : [];
        $crafted = $profession === null || $kind === null ? DB::select(<<<'SQL'
            select c.character_id, sum(coalesce(c.quantity, 1)) as quantity, sum(coalesce(c.quantity, 1) * p.copper) as worth, sum(coalesce(c.quantity, 1) * p.other) as other_worth
            from crafts c
            left join
            SQL.' '.EarningsSql::PRICES.' on p.item_id = c.item_id and p.day = '.EarningsSql::CRAFT_DAY.<<<'SQL'

            where c.counted and c.item_id = :item and c.character_id = any(:chars::bigint[])
              and (:line::int is null or c.profession_id = :line::int)
              and (:since::timestamptz is null or c.at >= :since::timestamptz)
            group by c.character_id
            SQL, [...$scope->bindings(), ...$prices->itemBindings($basis), 'item' => $item, 'line' => $profession?->skillLine()]) : [];
        $totals = [];
        foreach ([...$gathered, ...$crafted] as $row) {
            $id = (int) $row->character_id;
            $total = $totals[$id] ?? ['quantity' => 0, 'worth' => null, 'other_worth' => null];
            $totals[$id] = [
                'quantity' => $total['quantity'] + (int) $row->quantity,
                'worth' => $row->worth === null ? $total['worth'] : ($total['worth'] ?? 0) + (int) $row->worth,
                'other_worth' => $row->other_worth === null ? $total['other_worth'] : ($total['other_worth'] ?? 0) + (int) $row->other_worth,
            ];
        }
        uasort($totals, fn (array $a, array $b): int => $b['quantity'] <=> $a['quantity']);

        return array_map(fn (int $id, array $total): array => ['character_id' => $id, ...$total], array_keys($totals), $totals);
    }

    /**
     * The reagents of the costed crafts of the item in the tab: a craft is costed when every reagent of its recipe and its
     * item have a value (docs/DESIGN.md, Your professions), so the crafts left out of the item's cost figure are left out
     * here too. The quantity of a reagent is its quantity in the recipe times those crafts, and the costs add up to the
     * item's cost figure, each reagent at its cost on the day of the craft. `each` is the cost over the quantity. The
     * figures on the other basis (`other_`) count the crafts that are costed on that basis.
     *
     * Raw SQL: the costed test is the crafted table expression the other reads of the page share.
     *
     * @return list<array{item_id: int, name: string|null, quantity: int, each: int|null, other_each: int|null, from: string|null, cost: int|null, other_cost: int|null}>
     */
    private function reagents(EarningsScope $scope, PriceBook $prices, PriceBasis $basis, int $item, ?Profession $profession): array
    {
        if ($profession?->gatherKind() !== null) {
            return [];
        }
        $rows = DB::select('with '.EarningsSql::CRAFTED.<<<'SQL'

            select r.item_id, sum(r.quantity)::bigint as quantity, sum(r.quantity * rp.copper)::bigint as cost,
                   (sum(r.quantity) filter (where c.other_costed))::bigint as other_quantity,
                   (sum(r.quantity * rp.other) filter (where c.other_costed))::bigint as other_cost,
                   (select n.name from names n where n.kind = :names and n.id = r.item_id order by n.votes desc, n.name limit 1) as name
            from crafted c
            join recipe_reagents r on r.recipe_spell_id = c.recipe_id
            left join
            SQL.' '.EarningsSql::REAGENT_PRICES.' on rp.item_id = r.item_id and rp.day = '.EarningsSql::CRAFT_DAY.<<<'SQL'

            where c.costed and c.item_id = :item and (:line::int is null or c.profession_id = :line::int)
            group by r.item_id
            order by r.item_id
            SQL, [...$scope->bindings(), ...$prices->bindings($basis), 'names' => NameKind::Item->value, 'item' => $item, 'line' => $profession?->skillLine()]);

        return array_values(array_map(function (stdClass $row) use ($prices): array {
            $quantity = (int) $row->quantity;
            $cost = $row->cost === null ? null : (int) $row->cost;
            $otherQuantity = (int) ($row->other_quantity ?? 0);
            $otherCost = $row->other_cost === null ? null : (int) $row->other_cost;

            return [
                'item_id' => (int) $row->item_id, 'name' => $row->name === null ? null : (string) $row->name, 'quantity' => $quantity,
                'each' => $cost === null || $quantity === 0 ? null : (int) round($cost / $quantity),
                'other_each' => $otherCost === null || $otherQuantity === 0 ? null : (int) round($otherCost / $otherQuantity),
                'from' => $prices->reagents[(int) $row->item_id]['from'] ?? null,
                'cost' => $cost, 'other_cost' => $otherCost,
            ];
        }, $rows));
    }
}
