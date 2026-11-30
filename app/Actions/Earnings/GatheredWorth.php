<?php

namespace App\Actions\Earnings;

use App\Support\EarningsScope;
use App\Support\EarningsSql;
use App\Support\PriceBasis;
use App\Support\PriceBook;
use App\Support\RollupRead;
use Illuminate\Support\Facades\DB;
use stdClass;

class GatheredWorth
{
    public function __construct(private readonly RollupRead $read) {}

    /**
     * The worth of what the characters gathered, for each gathering kind, character and UTC day, on the basis asked for
     * (`worth`) and on the other one (`other`), and the time and the attempts of each kind. The worth of an item is its
     * quantity times its value on that basis; an item with no value adds nothing. A day has a row when an item of it has a
     * value on either basis.
     *
     * Raw SQL: `lag` over a run of attempts and the join of an `unnest` of the price book have no builder methods.
     *
     * @return array{days: list<array{kind: string, character_id: int, day: string, worth: int, other: int}>, kinds: array<string, array{nodes: int, seconds: float}>}
     */
    public function handle(EarningsScope $scope, PriceBook $prices, PriceBasis $basis): array
    {
        /** @var array{days: list<array{kind: string, character_id: int, day: string, worth: int, other: int}>, kinds: array<string, array{nodes: int, seconds: float}>} */
        return $this->read->kept('earnings-gathered', [...$scope->inputs(), 'prices' => $prices->key(), 'basis' => $basis->value], fn (): array => [
            'days' => $this->days($scope, $prices, $basis),
            'kinds' => $this->kinds($scope),
        ]);
    }

    /** @return list<array{kind: string, character_id: int, day: string, worth: int, other: int}> */
    private function days(EarningsScope $scope, PriceBook $prices, PriceBasis $basis): array
    {
        $rows = DB::select(<<<'SQL'
            select g.kind, g.character_id, g.day, coalesce(sum(g.qty * p.copper), 0)::bigint as worth, coalesce(sum(g.qty * p.other), 0)::bigint as other
            from (
                select i.kind, i.character_id, i.item_id,
            SQL.' '.EarningsSql::GATHER_DAY.<<<'SQL'

                    as day, sum(i.quantity) as qty
                from gather_items i
            SQL.' '.EarningsSql::PRODUCER.<<<'SQL'

                where i.counted and i.character_id = any(:chars::bigint[])
                  and (:since::timestamptz is null or (i.at >= :since::timestamptz and coalesce(pr.at, i.at) >= :since::timestamptz))
                group by 1, 2, 3, 4
            ) g
            left join
            SQL.' '.EarningsSql::PRICES.<<<'SQL'

                on p.item_id = g.item_id and p.day = g.day
            group by g.kind, g.character_id, g.day
            having count(p.copper) > 0 or count(p.other) > 0
            SQL, [...$scope->bindings(), ...$prices->itemBindings($basis)]);

        return array_values(array_map(fn (stdClass $row): array => ['kind' => (string) $row->kind, 'character_id' => (int) $row->character_id, 'day' => (string) $row->day, 'worth' => (int) $row->worth, 'other' => (int) $row->other], $rows));
    }

    /** @return array<string, array{nodes: int, seconds: float}> */
    private function kinds(EarningsScope $scope): array
    {
        $rows = DB::select('with '.EarningsSql::ATTEMPTS.' select kind, count(*) as nodes, sum(t) as seconds from attempts group by kind', $scope->bindings());
        $out = [];
        foreach ($rows as $row) {
            $out[(string) $row->kind] = ['nodes' => (int) $row->nodes, 'seconds' => (float) $row->seconds];
        }

        return $out;
    }
}
