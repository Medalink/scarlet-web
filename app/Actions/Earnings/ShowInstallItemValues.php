<?php

namespace App\Actions\Earnings;

use App\Actions\Public\ItemValues;
use App\Models\Market;

class ShowInstallItemValues
{
    public function __construct(private readonly ItemValues $values, private readonly VendorAsks $asks) {}

    /**
     * What the items are worth at today's prices, as the app reads them, with the credit AHledger's terms ask to show beside them.
     * An item a vendor was seen to sell also carries the lowest price a vendor asked for it, `vendor_buy`; it does not change `copper`.
     *
     * @param  list<int>  $ids
     * @return array{scanned_at: string|null, credit: array{name: string, url: string}, values: list<array{item_id: int, copper: int, from: string, vendor_buy?: int}>}
     */
    public function handle(array $ids): array
    {
        $worth = $this->values->handle($ids);
        $asks = $this->asks->handle(array_keys($worth['values']));
        $values = [];
        foreach ($worth['values'] as $id => $value) {
            $row = ['item_id' => $id, 'copper' => $value['copper'], 'from' => $value['from']];
            if (isset($asks[$id])) {
                $row['vendor_buy'] = $asks[$id];
            }
            $values[] = $row;
        }

        return ['scanned_at' => $worth['scanned_at'], 'credit' => ['name' => Market::CREDIT, 'url' => Market::SITE], 'values' => $values];
    }
}
