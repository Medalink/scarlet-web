<?php

namespace App\Actions\Earnings;

use App\Support\EarningsScope;
use App\Support\EarningsSql;
use App\Support\PriceBasis;
use App\Support\PriceBook;
use App\Support\RollupRead;
use Illuminate\Support\Facades\DB;
use stdClass;

class CraftedWorth
{
    public function __construct(private readonly RollupRead $read) {}

    /**
     * What the characters crafted, for each skill line, character and UTC day: crafts, items, skill gained, the worth of
     * what they made, and over the costed crafts the reagent cost and the profit. A craft is costed when its recipe has
     * reagents on record, each with a value, and its item has a value. Crafts with no recipe on record are counted in
     * `no_recipe`, and the other crafts that are not costed in `unpriced`; neither has a cost or a profit. A craft with no
     * item is a craft and a skill gain and nothing else: no row of the page shows it, so it adds no item, worth, cost or profit.
     * `recipes` is the number of distinct recipes of each skill line.
     *
     * Raw SQL: the per-craft cost joins an `unnest` of the price book to the recipes' reagents, which the builder cannot express.
     *
     * @return array{days: list<array{line: int, character_id: int, day: string, crafts: int, items: int, ups: int, no_recipe: int, unpriced: int, costed: int, worth: int, cost: int, profit: int, other_worth: int, other_cost: int, other_profit: int}>, recipes: array<int, int>}
     */
    public function handle(EarningsScope $scope, PriceBook $prices, PriceBasis $basis): array
    {
        /** @var array{days: list<array{line: int, character_id: int, day: string, crafts: int, items: int, ups: int, no_recipe: int, unpriced: int, costed: int, worth: int, cost: int, profit: int, other_worth: int, other_cost: int, other_profit: int}>, recipes: array<int, int>} */
        return $this->read->kept('earnings-crafted', [...$scope->inputs(), 'prices' => $prices->key(), 'basis' => $basis->value], fn (): array => [
            'days' => $this->days($scope, $prices, $basis),
            'recipes' => $this->recipes($scope, $prices, $basis),
        ]);
    }

    /** @return list<array{line: int, character_id: int, day: string, crafts: int, items: int, ups: int, no_recipe: int, unpriced: int, costed: int, worth: int, cost: int, profit: int, other_worth: int, other_cost: int, other_profit: int}> */
    private function days(EarningsScope $scope, PriceBook $prices, PriceBasis $basis): array
    {
        $rows = DB::select('with '.EarningsSql::CRAFTED.<<<'SQL'

            select profession_id, character_id, (at at time zone 'UTC')::date as day,
                   count(*) as crafts, coalesce(sum(qty) filter (where item_id is not null), 0)::bigint as items, count(*) filter (where skill_up) as ups,
                   count(*) filter (where not known and item_id is not null) as no_recipe,
                   count(*) filter (where known and not costed and item_id is not null) as unpriced,
                   count(*) filter (where costed and item_id is not null) as costed,
                   coalesce(sum(worth) filter (where item_id is not null), 0)::bigint as worth,
                   coalesce(sum(cost) filter (where costed and item_id is not null), 0)::bigint as cost,
                   coalesce(sum(worth - cost) filter (where costed and item_id is not null), 0)::bigint as profit,
                   coalesce(sum(other_worth) filter (where item_id is not null), 0)::bigint as other_worth,
                   coalesce(sum(other_cost) filter (where other_costed and item_id is not null), 0)::bigint as other_cost,
                   coalesce(sum(other_worth - other_cost) filter (where other_costed and item_id is not null), 0)::bigint as other_profit
            from crafted
            where profession_id is not null
            group by 1, 2, 3
            SQL, [...$scope->bindings(), ...$prices->bindings($basis)]);

        return array_values(array_map(fn (stdClass $row): array => [
            'line' => (int) $row->profession_id, 'character_id' => (int) $row->character_id, 'day' => (string) $row->day,
            'crafts' => (int) $row->crafts, 'items' => (int) $row->items, 'ups' => (int) $row->ups,
            'no_recipe' => (int) $row->no_recipe, 'unpriced' => (int) $row->unpriced, 'costed' => (int) $row->costed, 'worth' => (int) $row->worth, 'cost' => (int) $row->cost, 'profit' => (int) $row->profit,
            'other_worth' => (int) $row->other_worth, 'other_cost' => (int) $row->other_cost, 'other_profit' => (int) $row->other_profit,
        ], $rows));
    }

    /** @return array<int, int> */
    private function recipes(EarningsScope $scope, PriceBook $prices, PriceBasis $basis): array
    {
        $rows = DB::select('with '.EarningsSql::CRAFTED.' select profession_id, count(distinct recipe_id) as recipes from crafted where profession_id is not null group by 1', [...$scope->bindings(), ...$prices->bindings($basis)]);
        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row->profession_id] = (int) $row->recipes;
        }

        return $out;
    }
}
