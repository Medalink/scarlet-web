<?php

namespace App\Actions\Earnings;

use App\Actions\Market\ShowMarketCredit;
use App\Actions\Public\ItemValues;

class ShowInstallItemValues
{
    public function __construct(private readonly ItemValues $values, private readonly VendorAsks $asks, private readonly ShowMarketCredit $credit) {}

    /**
     * What the items are worth at today's prices, as the app reads them, with the sources they come from: `credit` is
     * the link AHledger's terms ask to show beside its prices, null when no AHledger market is read, and `credits` names
     * every source used.
     * An item a vendor was seen to sell also carries the lowest price a vendor asked for it, `vendor_buy`; it does not change `copper`.
     * An item with an asking price and no value is returned with `vendor_buy` alone, since that price is what it costs as a reagent.
     *
     * @param  list<int>  $ids
     * @return array{scanned_at: string|null, credit: array{name: string, url: string}|null, credits: list<string>, values: list<array{item_id: int, copper?: int, from?: string, vendor_buy?: int}>}
     */
    public function handle(array $ids): array
    {
        $worth = $this->values->handle($ids);
        $asks = $this->asks->handle($ids);
        $values = [];
        foreach (array_values(array_unique($ids)) as $id) {
            $row = ['item_id' => $id];
            if (isset($worth['values'][$id])) {
                $row += ['copper' => $worth['values'][$id]['copper'], 'from' => $worth['values'][$id]['from']];
            }
            if (isset($asks[$id])) {
                $row['vendor_buy'] = $asks[$id];
            }
            if (count($row) > 1) {
                $values[] = $row;
            }
        }

        return ['scanned_at' => $worth['scanned_at'], ...$this->credit->handle(), 'values' => $values];
    }
}
