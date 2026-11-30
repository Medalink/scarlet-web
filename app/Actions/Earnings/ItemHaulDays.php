<?php

namespace App\Actions\Earnings;

use App\Support\EarningsScope;
use App\Support\EarningsSql;
use App\Support\Profession;
use App\Support\RollupRead;
use Illuminate\Support\Facades\DB;

class ItemHaulDays
{
    public function __construct(private readonly RollupRead $read) {}

    /**
     * How many units of one item the characters gathered and crafted on each UTC day of the scope and period, in the tab:
     * gathered units of the tab's kind and crafted units of its skill line, both on the All tab. Oldest day first.
     *
     * Raw SQL: the day of a gathered item comes from the lateral join that finds its producing attempt.
     *
     * @return array<string, int>
     */
    public function handle(EarningsScope $scope, int $item, ?Profession $profession): array
    {
        /** @var array<string, int> */
        return $this->read->kept('earnings-item-hauls', [...$scope->inputs(), 'item' => $item, 'profession' => $profession?->value], function () use ($scope, $item, $profession): array {
            $kind = $profession?->gatherKind();
            $gathered = $profession === null || $kind !== null ? DB::select(<<<'SQL'
                select
                SQL.' '.EarningsSql::GATHER_DAY.<<<'SQL'

                    as day, sum(i.quantity) as qty
                from gather_items i
                SQL.' '.EarningsSql::PRODUCER.<<<'SQL'

                where i.counted and i.item_id = :item and i.character_id = any(:chars::bigint[])
                  and (:gkind::text is null or i.kind = :gkind::text)
                  and (:since::timestamptz is null or (i.at >= :since::timestamptz and coalesce(pr.at, i.at) >= :since::timestamptz))
                group by 1
                SQL, [...$scope->bindings(), 'item' => $item, 'gkind' => $kind?->value]) : [];
            $crafted = $profession === null || $kind === null ? DB::select(<<<'SQL'
                select
                SQL.' '.EarningsSql::CRAFT_DAY.<<<'SQL'

                    as day, sum(coalesce(c.quantity, 1)) as qty
                from crafts c
                where c.counted and c.item_id = :item and c.character_id = any(:chars::bigint[])
                  and (:line::int is null or c.profession_id = :line::int)
                  and (:since::timestamptz is null or c.at >= :since::timestamptz)
                group by 1
                SQL, [...$scope->bindings(), 'item' => $item, 'line' => $profession?->skillLine()]) : [];
            $days = [];
            foreach ([...$gathered, ...$crafted] as $row) {
                $day = substr((string) $row->day, 0, 10);
                $days[$day] = ($days[$day] ?? 0) + (int) $row->qty;
            }
            ksort($days);

            return $days;
        });
    }
}
