<?php

namespace App\Actions\Earnings;

use App\Support\EarningsScope;
use App\Support\EarningsSql;
use App\Support\PriceBook;
use App\Support\RollupRead;
use Illuminate\Support\Facades\DB;
use stdClass;

class GatheredWorth
{
    public function __construct(private readonly RollupRead $read) {}

    /**
     * The worth of what the characters gathered, for each gathering kind, character and UTC day, and the time and the
     * attempts of each kind. The worth of an item is its quantity times today's value; an item with no value adds
     * nothing.
     *
     * Raw SQL: `lag` over a run of attempts and the join of an `unnest` of the price book have no builder methods.
     *
     * @return array{days: list<array{kind: string, character_id: int, day: string, worth: int}>, kinds: array<string, array{nodes: int, seconds: float}>}
     */
    public function handle(EarningsScope $scope, PriceBook $prices): array
    {
        /** @var array{days: list<array{kind: string, character_id: int, day: string, worth: int}>, kinds: array<string, array{nodes: int, seconds: float}>} */
        return $this->read->kept('earnings-gathered', [...$scope->inputs(), 'prices' => $prices->key()], fn (): array => [
            'days' => $this->days($scope, $prices),
            'kinds' => $this->kinds($scope),
        ]);
    }

    /** @return list<array{kind: string, character_id: int, day: string, worth: int}> */
    private function days(EarningsScope $scope, PriceBook $prices): array
    {
        $rows = DB::select(<<<'SQL'
            select i.kind, i.character_id, (coalesce(pr.at, i.at) at time zone 'UTC')::date as day, sum(i.quantity * p.copper)::bigint as worth
            from gather_items i
            join unnest(:ids::bigint[], :copper::bigint[]) as p(item_id, copper) on p.item_id = i.item_id
            SQL.' '.EarningsSql::PRODUCER.<<<'SQL'

            where i.counted and i.character_id = any(:chars::bigint[])
              and (:since::timestamptz is null or (i.at >= :since::timestamptz and coalesce(pr.at, i.at) >= :since::timestamptz))
            group by 1, 2, 3
            SQL, [...$scope->bindings(), 'ids' => $prices->bindings()['ids'], 'copper' => $prices->bindings()['copper']]);

        return array_values(array_map(fn (stdClass $row): array => ['kind' => (string) $row->kind, 'character_id' => (int) $row->character_id, 'day' => (string) $row->day, 'worth' => (int) $row->worth], $rows));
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
