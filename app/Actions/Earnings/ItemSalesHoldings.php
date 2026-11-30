<?php

namespace App\Actions\Earnings;

use App\Support\EarningsScope;
use App\Support\EarningsSql;
use App\Support\PriceBasis;
use App\Support\PriceBook;
use App\Support\Profession;
use App\Support\RollupRead;
use App\Support\SalesInputs;
use App\Support\SalesStatus;
use App\Support\SaleVia;
use App\Support\SharingGroups;
use Illuminate\Support\Facades\DB;

class ItemSalesHoldings
{
    public function __construct(private readonly RollupRead $read, private readonly SharingGroups $groups) {}

    /**
     * What became of the units of one item that the characters of the scope gathered or crafted in the tab and period
     * (docs/DESIGN.md, Your professions): the units and copper sold at auction and to vendors, and the units still held,
     * valued on the basis asked for and on the other one, each at the value of the UTC day of the origin it matches. The origins are the times of the item's hauls and crafts the tab holds; a sale or a holding
     * whose `obtained_at` falls within 2 seconds before to 5 seconds after an origin of the same character is counted once.
     *
     * A character with an origin whose sales are blocked or not built makes `needs` list the labels of the sharing groups
     * it lacks, and `pending` true when it lacks none (the build has not run), and every figure is 0, since a figure from
     * the other characters would be partial.
     *
     * Raw SQL: the origins come from a lateral join and the matching is a range test the builder cannot express.
     *
     * @return array{needs: list<string>, pending: bool, auction: array{units: int, copper: int}, vendor: array{units: int, copper: int}, held: array{units: int, copper: int, other: int}}
     */
    public function handle(EarningsScope $scope, PriceBook $prices, PriceBasis $basis, int $item, ?Profession $profession): array
    {
        /** @var array{needs: list<string>, pending: bool, auction: array{units: int, copper: int}, vendor: array{units: int, copper: int}, held: array{units: int, copper: int, other: int}} */
        return $this->read->kept('earnings-sold', [...$scope->inputs(), 'prices' => $prices->key(), 'basis' => $basis->value, 'item' => $item, 'profession' => $profession?->value], fn (): array => $this->read($scope, $prices, $basis, $item, $profession));
    }

    /** @return array{needs: list<string>, pending: bool, auction: array{units: int, copper: int}, vendor: array{units: int, copper: int}, held: array{units: int, copper: int, other: int}} */
    private function read(EarningsScope $scope, PriceBook $prices, PriceBasis $basis, int $item, ?Profession $profession): array
    {
        $kind = $profession?->gatherKind();
        $bindings = [
            ...$scope->bindings(), 'item' => $item, 'gkind' => $kind?->value, 'line' => $profession?->skillLine(),
            'gather' => $profession === null || $kind !== null ? 1 : 0, 'craft' => $profession === null || $kind === null ? 1 : 0,
        ];
        $blocked = $this->blocked($bindings);
        $none = ['units' => 0, 'copper' => 0];
        if ($blocked['needs'] !== [] || $blocked['pending']) {
            return [...$blocked, 'auction' => $none, 'vendor' => $none, 'held' => [...$none, 'other' => 0]];
        }
        $sold = [];
        foreach (DB::select('with '.self::ORIGINS.<<<'SQL'

            select s.via, sum(s.units) as units, sum(s.copper) as copper
            from character_sales s
            where s.item_id = :item and exists (
                select 1 from origins o where o.character_id = s.character_id
                  and s.obtained_at between o.at - interval '2 seconds' and o.at + interval '5 seconds'
            )
            group by s.via
            SQL, $bindings) as $row) {
            $sold[(string) $row->via] = ['units' => (int) $row->units, 'copper' => (int) $row->copper];
        }
        $held = ['units' => 0, 'copper' => 0, 'other' => 0];
        foreach (DB::select('with '.self::ORIGINS.<<<'SQL'

            select o.day, sum(h.units) as units
            from character_holdings h
            join lateral (
                select o.day from origins o where o.character_id = h.character_id
                  and h.obtained_at between o.at - interval '2 seconds' and o.at + interval '5 seconds'
                order by abs(extract(epoch from h.obtained_at - o.at)), o.at
                limit 1
            ) o on true
            where h.item_id = :item
            group by o.day
            SQL, $bindings) as $row) {
            $units = (int) $row->units;
            $day = substr((string) $row->day, 0, 10);
            $held = [
                'units' => $held['units'] + $units,
                'copper' => $held['copper'] + $units * ($prices->value($basis, $item, $day) ?? 0),
                'other' => $held['other'] + $units * ($prices->value($basis->other(), $item, $day) ?? 0),
            ];
        }

        return [
            ...$blocked, 'auction' => $sold[SaleVia::Auction->value] ?? $none, 'vendor' => $sold[SaleVia::Vendor->value] ?? $none,
            'held' => $held,
        ];
    }

    /**
     * The characters with an origin of the item whose sales are not built: the labels of the required groups they lack,
     * and whether one has every required group and no build yet.
     *
     * @param  array<string, mixed>  $bindings
     * @return array{needs: list<string>, pending: bool}
     */
    private function blocked(array $bindings): array
    {
        $rows = DB::select('with '.self::ORIGINS.<<<'SQL'

            select distinct o.character_id, st.status, st.missing_groups
            from origins o
            left join character_sale_summaries st on st.character_id = o.character_id
            where st.status is distinct from :built
            SQL, [...$bindings, 'built' => SalesStatus::Built->value]);
        $keys = [];
        $pending = false;
        foreach ($rows as $row) {
            $missing = $row->missing_groups === null ? [] : array_intersect(SalesInputs::REQUIRED, (array) json_decode((string) $row->missing_groups, true, 512, JSON_THROW_ON_ERROR));
            $pending = $pending || $missing === [];
            $keys = [...$keys, ...$missing];
        }
        $labels = $this->groups->labels();
        $lacking = array_values(array_filter(SalesInputs::REQUIRED, fn (string $key): bool => in_array($key, $keys, true)));

        return ['needs' => array_map(fn (string $key): string => $labels[$key] ?? $key, $lacking), 'pending' => $pending];
    }

    /** The times of the item's hauls and crafts in the tab and period, per character, as the common table expression `origins`. */
    private const string ORIGINS = <<<'SQL'
            origins as (
                select i.character_id, i.at,
            SQL.' '.EarningsSql::GATHER_DAY.<<<'SQL'

                    as day
                from gather_items i
            SQL.' '.EarningsSql::PRODUCER.<<<'SQL'

                where :gather::int = 1 and i.counted and i.item_id = :item and i.character_id = any(:chars::bigint[])
                  and (:gkind::text is null or i.kind = :gkind::text)
                  and (:since::timestamptz is null or (i.at >= :since::timestamptz and coalesce(pr.at, i.at) >= :since::timestamptz))
                union all
                select c.character_id, c.at,
            SQL.' '.EarningsSql::CRAFT_DAY.<<<'SQL'

                    as day
                from crafts c
                where :craft::int = 1 and c.counted and c.item_id = :item and c.character_id = any(:chars::bigint[])
                  and (:line::int is null or c.profession_id = :line::int)
                  and (:since::timestamptz is null or c.at >= :since::timestamptz)
            )
            SQL;
}
