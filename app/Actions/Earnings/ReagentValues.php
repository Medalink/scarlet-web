<?php

namespace App\Actions\Earnings;

use App\Actions\Public\ItemValues;
use App\Support\ItemValueSource;

class ReagentValues
{
    public function __construct(private readonly ItemValues $values, private readonly ItemDayValues $dayValues, private readonly VendorAsks $asks) {}

    /**
     * What each reagent costs a craft, in copper, today and on each of the given UTC days, and where today's figure comes
     * from. A reagent's cost is the lower of its value (the rule every item has, on that day or today) and the lowest
     * price a vendor asked for it, which is the same on every day; a reagent with no value costs what the vendor asks. A tie
     * goes to the market. A reagent with neither costs nothing: it is left out of `values`, and its day is null in `days`.
     *
     * @param  list<array{int, string}>  $pairs  reagent item id and UTC day (`YYYY-MM-DD`)
     * @return array{values: array<int, array{copper: int, from: string}>, days: array<int, array<string, int|null>>, scanned_at: string|null}
     */
    public function handle(array $pairs): array
    {
        $ids = array_values(array_unique(array_column($pairs, 0)));
        $worth = $this->values->handle($ids);
        $asks = $this->asks->handle($ids);
        $values = $worth['values'];
        foreach ($asks as $id => $ask) {
            if (! isset($values[$id]) || $ask < $values[$id]['copper']) {
                $values[$id] = ['copper' => $ask, 'from' => ItemValueSource::Vendor->value];
            }
        }
        $market = $this->dayValues->handle($pairs);
        $days = [];
        foreach ($pairs as [$id, $day]) {
            $value = $market[$id][$day]['copper'] ?? null;
            $ask = $asks[$id] ?? null;
            $days[$id][$day] = $ask === null ? $value : ($value === null ? $ask : min($value, $ask));
        }

        return ['values' => $values, 'days' => $days, 'scanned_at' => $worth['scanned_at']];
    }
}
