<?php

namespace App\Actions\Earnings;

use App\Actions\Public\ItemValues;

class ReagentValues
{
    public function __construct(private readonly ItemValues $values) {}

    /**
     * What each reagent costs a craft, in copper and where the figure comes from. Today that is the value rule every
     * item has; a vendor buy price for the reagents a vendor sells goes here, and nowhere else.
     *
     * @param  list<int>  $ids
     * @return array{values: array<int, array{copper: int, from: string}>, scanned_at: string|null}
     */
    public function handle(array $ids): array
    {
        return $this->values->handle($ids);
    }
}
