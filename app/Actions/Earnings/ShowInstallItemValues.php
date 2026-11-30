<?php

namespace App\Actions\Earnings;

use App\Actions\Public\ItemValues;
use App\Models\Market;

class ShowInstallItemValues
{
    public function __construct(private readonly ItemValues $values) {}

    /**
     * What the items are worth at today's prices, as the app reads them, with the credit AHledger's terms ask to show beside them.
     *
     * @param  list<int>  $ids
     * @return array{scanned_at: string|null, credit: array{name: string, url: string}, values: list<array{item_id: int, copper: int, from: string}>}
     */
    public function handle(array $ids): array
    {
        $worth = $this->values->handle($ids);
        $values = [];
        foreach ($worth['values'] as $id => $value) {
            $values[] = ['item_id' => $id, 'copper' => $value['copper'], 'from' => $value['from']];
        }

        return ['scanned_at' => $worth['scanned_at'], 'credit' => ['name' => Market::CREDIT, 'url' => Market::SITE], 'values' => $values];
    }
}
