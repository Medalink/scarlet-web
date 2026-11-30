<?php

namespace App\Actions\Earnings;

use Illuminate\Support\Carbon;

class ShowInstallItemValueDays
{
    public function __construct(
        private readonly ItemDayValues $values,
        private readonly FirstMarketDays $firstDays,
        private readonly MarketRecordStart $recordStart,
    ) {}

    /**
     * What the items were worth on each past UTC day from `$from` to yesterday, by the day value of the earnings page
     * (docs/API.md, GET /installs/me/item-values/days). The answer starts at the later of `$from` and the day the market
     * record starts. An item no market has priced is worth its vendor price on every day; one that has a first day on
     * record has no days before it. With no market record there is nothing to answer.
     *
     * @param  list<int>  $ids
     * @return array{from: string, to: string, recorded_from: string|null, items: list<array{item_id: int, first: string|null, days: list<array{string, int}>}>}
     */
    public function handle(array $ids, string $from): array
    {
        $to = Carbon::now('UTC')->subDay()->toDateString();
        $recorded = $this->recordStart->handle();
        $start = $recorded === null ? $from : max($from, $recorded);
        if ($recorded === null || $start > $to) {
            return ['from' => $start, 'to' => $to, 'recorded_from' => $recorded, 'items' => []];
        }
        $ids = array_values(array_unique($ids));
        $first = $this->firstDays->handle($ids);
        $pairs = [];
        foreach ($ids as $id) {
            for ($day = Carbon::parse(max($start, $first[$id] ?? $start), 'UTC'); $day->toDateString() <= $to; $day->addDay()) {
                $pairs[] = [$id, $day->toDateString()];
            }
        }
        $worth = $this->values->handle($pairs);

        $items = [];
        foreach ($ids as $id) {
            $days = [];
            foreach ($worth[$id] ?? [] as $day => $value) {
                $days[] = [$day, $value['copper']];
            }
            if ($days !== []) {
                usort($days, fn (array $a, array $b): int => $a[0] <=> $b[0]);
                $items[] = ['item_id' => $id, 'first' => $first[$id] ?? null, 'days' => $days];
            }
        }

        return ['from' => $start, 'to' => $to, 'recorded_from' => $recorded, 'items' => $items];
    }
}
