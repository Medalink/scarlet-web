<?php

namespace App\Actions\Earnings;

use App\Support\EarningsScope;
use App\Support\EarningsSql;
use App\Support\PriceBook;
use App\Support\RollupRead;
use Illuminate\Support\Facades\DB;
use stdClass;

class CraftedWorth
{
    public function __construct(private readonly RollupRead $read) {}

    /**
     * What the characters crafted, for each skill line, character and UTC day: crafts, items, skill gained, the worth of
     * what they made, and over the crafts whose recipe has reagents on record the worth, the reagent cost and the
     * profit. Crafts with no recipe on record are counted in `uncosted` and left out of cost and profit. A craft with no
     * item is a craft and a skill gain and nothing else: no row of the page shows it, so it adds no item, worth, cost or profit.
     * `recipes` is the number of distinct recipes of each skill line.
     *
     * Raw SQL: the per-craft cost joins an `unnest` of the price book to the recipes' reagents, which the builder cannot express.
     *
     * @return array{days: list<array{line: int, character_id: int, day: string, crafts: int, items: int, ups: int, uncosted: int, worth: int, cost: int, profit: int}>, recipes: array<int, int>}
     */
    public function handle(EarningsScope $scope, PriceBook $prices): array
    {
        /** @var array{days: list<array{line: int, character_id: int, day: string, crafts: int, items: int, ups: int, uncosted: int, worth: int, cost: int, profit: int}>, recipes: array<int, int>} */
        return $this->read->kept('earnings-crafted', [...$scope->inputs(), 'prices' => $prices->key()], fn (): array => [
            'days' => $this->days($scope, $prices),
            'recipes' => $this->recipes($scope, $prices),
        ]);
    }

    /** @return list<array{line: int, character_id: int, day: string, crafts: int, items: int, ups: int, uncosted: int, worth: int, cost: int, profit: int}> */
    private function days(EarningsScope $scope, PriceBook $prices): array
    {
        $rows = DB::select('with '.EarningsSql::CRAFTED.<<<'SQL'

            select profession_id, character_id, (at at time zone 'UTC')::date as day,
                   count(*) as crafts, coalesce(sum(qty) filter (where item_id is not null), 0)::bigint as items, count(*) filter (where skill_up) as ups,
                   count(*) filter (where not known and item_id is not null) as uncosted, coalesce(sum(worth) filter (where item_id is not null), 0)::bigint as worth,
                   coalesce(sum(cost) filter (where known and item_id is not null), 0)::bigint as cost,
                   coalesce(sum(worth) filter (where known and item_id is not null), 0)::bigint - coalesce(sum(cost) filter (where known and item_id is not null), 0)::bigint as profit
            from crafted
            where profession_id is not null
            group by 1, 2, 3
            SQL, [...$scope->bindings(), ...$prices->bindings()]);

        return array_values(array_map(fn (stdClass $row): array => [
            'line' => (int) $row->profession_id, 'character_id' => (int) $row->character_id, 'day' => (string) $row->day,
            'crafts' => (int) $row->crafts, 'items' => (int) $row->items, 'ups' => (int) $row->ups, 'uncosted' => (int) $row->uncosted,
            'worth' => (int) $row->worth, 'cost' => (int) $row->cost, 'profit' => (int) $row->profit,
        ], $rows));
    }

    /** @return array<int, int> */
    private function recipes(EarningsScope $scope, PriceBook $prices): array
    {
        $rows = DB::select('with '.EarningsSql::CRAFTED.' select profession_id, count(distinct recipe_id) as recipes from crafted where profession_id is not null group by 1', [...$scope->bindings(), ...$prices->bindings()]);
        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row->profession_id] = (int) $row->recipes;
        }

        return $out;
    }
}
