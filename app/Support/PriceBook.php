<?php

namespace App\Support;

/**
 * What the items of one read are worth today: the value of each item gathered or crafted and of each reagent, in copper,
 * as App\Actions\Public\ItemValues gives them, and the newest market scan behind them.
 */
final readonly class PriceBook
{
    /**
     * @param  array<int, array{copper: int, from: string}>  $items
     * @param  array<int, array{copper: int, from: string}>  $reagents
     */
    public function __construct(public array $items, public array $reagents, public ?string $scannedAt) {}

    /** @return array{ids: string, copper: string, rids: string, rcopper: string} */
    public function bindings(): array
    {
        return [
            'ids' => '{'.implode(',', array_keys($this->items)).'}',
            'copper' => '{'.implode(',', array_column($this->items, 'copper')).'}',
            'rids' => '{'.implode(',', array_keys($this->reagents)).'}',
            'rcopper' => '{'.implode(',', array_column($this->reagents, 'copper')).'}',
        ];
    }

    public function key(): string
    {
        return sha1(json_encode([$this->items, $this->reagents], JSON_THROW_ON_ERROR));
    }

    public function copper(int $itemId): ?int
    {
        return $this->items[$itemId]['copper'] ?? null;
    }

    public function from(int $itemId): ?string
    {
        return $this->items[$itemId]['from'] ?? null;
    }
}
