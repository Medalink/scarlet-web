<?php

namespace App\Actions\Earnings;

use App\Actions\Public\ItemValues;
use App\Support\ItemValueSource;

class ReagentValues
{
    public function __construct(private readonly ItemValues $values, private readonly VendorAsks $asks) {}

    /**
     * What each reagent costs a craft, in copper, and where the figure comes from. A reagent's cost is the lower of its
     * value (the rule every item has) and the lowest price a vendor asked for it; a reagent with no value costs what
     * the vendor asks. A tie goes to the market. A reagent with neither is left out.
     *
     * @param  list<int>  $ids
     * @return array{values: array<int, array{copper: int, from: string}>, scanned_at: string|null}
     */
    public function handle(array $ids): array
    {
        $worth = $this->values->handle($ids);
        $values = $worth['values'];
        foreach ($this->asks->handle($ids) as $id => $ask) {
            if (! isset($values[$id]) || $ask < $values[$id]['copper']) {
                $values[$id] = ['copper' => $ask, 'from' => ItemValueSource::Vendor->value];
            }
        }

        return ['values' => $values, 'scanned_at' => $worth['scanned_at']];
    }
}
