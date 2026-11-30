<?php

namespace App\Support;

/**
 * What an item is worth once its market price is known: the one rule of docs/DESIGN.md, Imported market prices, that
 * today's value (`ItemValues`) and a day's value (`ItemDayValues`) both apply, so the two cannot drift.
 */
final class ItemValueRule
{
    private const int POOR = 0;

    /**
     * A quest item is worth nothing. Poor items and items bound when picked up count at the vendor price. Any other item
     * is worth its market price when that is above the vendor price, else the vendor price, else nothing.
     *
     * @param  int|null  $market  the market price in copper, null when no market priced the item
     * @param  array<string, mixed>|null  $item  `sell_price`, `bind_type` and `quality` of the item's row, null with no row
     * @return array{copper: int, from: string}|null
     */
    public static function value(?int $market, ?array $item): ?array
    {
        $bind = $item === null || $item['bind_type'] === null ? null : ItemBind::tryFrom((int) $item['bind_type']);
        if ($bind === ItemBind::Quest) {
            return null;
        }
        $vendor = (int) ($item['sell_price'] ?? 0);
        $vendorOnly = $bind === ItemBind::Pickup || ($item !== null && $item['quality'] !== null && (int) $item['quality'] === self::POOR);
        if ($market !== null && ! $vendorOnly && $market > $vendor) {
            return ['copper' => $market, 'from' => ItemValueSource::Market->value];
        }

        return $vendor > 0 ? ['copper' => $vendor, 'from' => ItemValueSource::Vendor->value] : null;
    }
}
