<?php

namespace App\Support;

/**
 * What the items of one read are worth at both bases (docs/DESIGN.md, Your professions), in copper: for each item gathered
 * or crafted and each reagent of its recipes, today's value with where it comes from, and its value on each UTC day the scope has a row on.
 * A reagent's cost is the lower of its value and the vendor's asking price, which is the same on both bases. The newest
 * market scan behind today's values and the first day the market record covers come with it.
 */
final class PriceBook
{
    private ?string $hash = null;

    /**
     * @param  array<int, array{copper: int, from: string}>  $items  today's value by item
     * @param  array<int, array{copper: int, from: string}>  $reagents  today's cost by reagent
     * @param  array<int, array<string, int|null>>  $itemDays  value by item and day; null when the item had none that day
     * @param  array<int, array<string, int|null>>  $reagentDays  cost by reagent and day
     */
    public function __construct(
        public readonly array $items,
        public readonly array $reagents,
        public readonly array $itemDays,
        public readonly array $reagentDays,
        public readonly ?string $scannedAt,
        public readonly ?string $recordStart,
    ) {}

    /**
     * The relations `p(item_id, day, copper, other)` of the items and `rp(...)` of the reagents, as bindings of
     * `unnest(:ids, :days, :copper, :other)` and `unnest(:rids, :rdays, :rcopper, :rother)`: `copper` is the value on the
     * basis asked for and `other` the value on the other one. A value that does not exist is NULL.
     *
     * @return array{ids: string, days: string, copper: string, other: string, rids: string, rdays: string, rcopper: string, rother: string}
     */
    public function bindings(PriceBasis $basis): array
    {
        $reagents = $this->relation($this->reagents, $this->reagentDays, $basis);

        return [
            ...$this->itemBindings($basis),
            'rids' => $reagents['ids'], 'rdays' => $reagents['days'], 'rcopper' => $reagents['copper'], 'rother' => $reagents['other'],
        ];
    }

    /**
     * The items' half of `bindings()`, for a read that joins the items alone: a named binding no placeholder uses is an error.
     *
     * @return array{ids: string, days: string, copper: string, other: string}
     */
    public function itemBindings(PriceBasis $basis): array
    {
        $items = $this->relation($this->items, $this->itemDays, $basis);

        return ['ids' => $items['ids'], 'days' => $items['days'], 'copper' => $items['copper'], 'other' => $items['other']];
    }

    /** What the cache keys of the reads hold: both bases of every value. */
    public function key(): string
    {
        return $this->hash ??= sha1(json_encode([$this->items, $this->reagents, $this->itemDays, $this->reagentDays], JSON_THROW_ON_ERROR));
    }

    /** Today's value of an item. */
    public function copper(int $itemId): ?int
    {
        return $this->items[$itemId]['copper'] ?? null;
    }

    public function from(int $itemId): ?string
    {
        return $this->items[$itemId]['from'] ?? null;
    }

    /** The value of an item for something made on `$day` (`YYYY-MM-DD`) on a basis; null when it has none. */
    public function value(PriceBasis $basis, int $itemId, string $day): ?int
    {
        return $basis === PriceBasis::Now ? $this->copper($itemId) : ($this->itemDays[$itemId][$day] ?? null);
    }

    /**
     * @param  array<int, array{copper: int, from: string}>  $today
     * @param  array<int, array<string, int|null>>  $days
     * @return array{ids: string, days: string, copper: string, other: string}
     */
    private function relation(array $today, array $days, PriceBasis $basis): array
    {
        $ids = [];
        $dates = [];
        $copper = [];
        $other = [];
        foreach ($days as $id => $byDay) {
            foreach ($byDay as $day => $value) {
                $now = $today[$id]['copper'] ?? null;
                $ids[] = $id;
                $dates[] = $day;
                $copper[] = $basis === PriceBasis::Now ? $now : $value;
                $other[] = $basis === PriceBasis::Now ? $value : $now;
            }
        }
        $literal = fn (array $values): string => '{'.implode(',', array_map(fn (int|string|null $value): string => $value === null ? 'NULL' : (string) $value, $values)).'}';

        return ['ids' => $literal($ids), 'days' => $literal($dates), 'copper' => $literal($copper), 'other' => $literal($other)];
    }
}
