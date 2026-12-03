<?php

namespace App\Support\Battlenet;

/**
 * What one or more auction houses list, folded per item: how many units are for sale, and at which unit prices. A
 * listing without a buyout counts as units for sale but sets no price.
 */
final class AuctionBook
{
    /** @var array<int, int> */
    private array $units = [];

    /** @var array<int, array<int, int>> units for sale at each unit price, by item */
    private array $priced = [];

    public function add(int $item, int $unitPrice, int $quantity): void
    {
        $this->units[$item] = ($this->units[$item] ?? 0) + $quantity;
        if ($unitPrice > 0) {
            $this->priced[$item][$unitPrice] = ($this->priced[$item][$unitPrice] ?? 0) + $quantity;
        }
    }

    /** Adds everything `$other` lists, for the houses that make up one market cell. */
    public function merge(self $other): void
    {
        foreach ($other->units as $item => $units) {
            $this->units[$item] = ($this->units[$item] ?? 0) + $units;
        }
        foreach ($other->priced as $item => $prices) {
            foreach ($prices as $price => $units) {
                $this->priced[$item][$price] = ($this->priced[$item][$price] ?? 0) + $units;
            }
        }
    }

    public function isEmpty(): bool
    {
        return $this->units === [];
    }

    /** @return array<int, int> units for sale, by item */
    public function quantities(): array
    {
        return $this->units;
    }

    /**
     * One row for each item with a priced listing: the lowest unit price, the median unit price weighted by units for
     * sale, and the units for sale.
     *
     * @return list<array{item_id: int, min_buyout: int, median: int, quantity: int}>
     */
    public function rows(): array
    {
        $rows = [];
        foreach ($this->priced as $item => $prices) {
            ksort($prices);
            $total = array_sum($prices);
            $seen = 0;
            $median = 0;
            foreach ($prices as $price => $units) {
                $seen += $units;
                if ($seen * 2 >= $total) {
                    $median = $price;
                    break;
                }
            }
            $rows[] = ['item_id' => $item, 'min_buyout' => (int) array_key_first($prices), 'median' => $median, 'quantity' => $this->units[$item]];
        }

        return $rows;
    }
}
