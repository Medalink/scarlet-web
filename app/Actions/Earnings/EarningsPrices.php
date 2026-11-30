<?php

namespace App\Actions\Earnings;

use App\Actions\Public\ItemValues;
use App\Models\Market;
use App\Support\EarningsScope;
use App\Support\EarningsSql;
use App\Support\PriceBook;
use App\Support\RollupRead;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use stdClass;

class EarningsPrices
{
    public function __construct(
        private readonly RollupRead $read,
        private readonly ItemValues $items,
        private readonly ItemDayValues $itemDays,
        private readonly ReagentValues $reagents,
        private readonly MarketRecordStart $recordStart,
    ) {}

    /**
     * What every item gathered or crafted in the scope, and every reagent of its recipes, is worth today and on each UTC day
     * the scope has a row on (docs/DESIGN.md, Your professions), one book for both bases.
     */
    public function handle(EarningsScope $scope): PriceBook
    {
        /** @var array{items: array<int, array{copper: int, from: string}>, reagents: array<int, array{copper: int, from: string}>, item_days: array<int, array<string, int|null>>, reagent_days: array<int, array<string, int|null>>, scanned_at: string|null, record_start: string|null} $read */
        $read = $this->read->kept('earnings-prices', [...$scope->inputs(), 'markets' => $this->scans()], function () use ($scope): array {
            $pairs = $this->itemPairs($scope);
            $today = $this->items->handle(array_values(array_unique(array_column($pairs, 0))));
            $market = $this->itemDays->handle($pairs);
            $itemDays = [];
            foreach ($pairs as [$id, $day]) {
                $itemDays[$id][$day] = $market[$id][$day]['copper'] ?? null;
            }
            $reagents = $this->reagents->handle($this->reagentPairs($scope));

            return [
                'items' => $today['values'],
                'reagents' => $reagents['values'],
                'item_days' => $itemDays,
                'reagent_days' => $reagents['days'],
                'scanned_at' => max($today['scanned_at'] ?? '', $reagents['scanned_at'] ?? '') ?: null,
                'record_start' => $this->recordStart->handle(),
            ];
        });

        return new PriceBook($read['items'], $read['reagents'], $read['item_days'], $read['reagent_days'], $read['scanned_at'], $read['record_start']);
    }

    /**
     * The enabled markets with the scan each one holds, which the kept book is keyed on: a new scan or a market turned on
     * or off is a new book at once, not after the kept answer has aged out.
     *
     * @return array<string, string|null>
     */
    private function scans(): array
    {
        /** @var array<string, string|null> */
        return Market::query()->where('enabled', true)->orderBy('id')->pluck('scanned_at', 'id')->map(fn (?Carbon $at): ?string => $at?->toIso8601String())->all();
    }

    /**
     * The distinct item and UTC day of every gathered item and every crafted item of the scope, with the day each read
     * prices it on. Raw SQL: the day of a gathered item comes from the lateral join that finds its producing attempt.
     *
     * @return list<array{int, string}>
     */
    private function itemPairs(EarningsScope $scope): array
    {
        return $this->pairs(DB::select(<<<'SQL'
            select i.item_id,
            SQL.' '.EarningsSql::GATHER_DAY.<<<'SQL'

                as day
            from gather_items i
            SQL.' '.EarningsSql::PRODUCER.<<<'SQL'

            where i.counted and i.character_id = any(:chars::bigint[])
              and (:since::timestamptz is null or (i.at >= :since::timestamptz and coalesce(pr.at, i.at) >= :since::timestamptz))
            union
            select c.item_id,
            SQL.' '.EarningsSql::CRAFT_DAY.<<<'SQL'

                as day
            from crafts c
            where c.counted and c.item_id is not null and c.character_id = any(:chars::bigint[])
              and (:since::timestamptz is null or c.at >= :since::timestamptz)
            SQL, $scope->bindings()));
    }

    /**
     * The distinct reagent and UTC day of every craft of the scope, the day the recipe's cost is priced on.
     *
     * @return list<array{int, string}>
     */
    private function reagentPairs(EarningsScope $scope): array
    {
        return $this->pairs(DB::select(<<<'SQL'
            select distinct r.item_id,
            SQL.' '.EarningsSql::CRAFT_DAY.<<<'SQL'

                as day
            from crafts c
            join recipe_reagents r on r.recipe_spell_id = c.recipe_id
            where c.counted and c.character_id = any(:chars::bigint[])
              and (:since::timestamptz is null or c.at >= :since::timestamptz)
            SQL, $scope->bindings()));
    }

    /**
     * @param  array<int, stdClass>  $rows
     * @return list<array{int, string}>
     */
    private function pairs(array $rows): array
    {
        return array_map(fn (stdClass $row): array => [(int) $row->item_id, substr((string) $row->day, 0, 10)], array_values($rows));
    }
}
