<?php

namespace App\Support;

/** What the items of a source's windows were worth an hour, under the one value rule and the market's daily volume. */
final class FarmingWorth
{
    /**
     * Copper an hour for the items of a source over `$hours` of farming. An item counts at its value in full up to what the
     * market sells in a day (`sold_x10 / 10` units), and every unit of an hour beyond that at the vendor price, as does every
     * unit whose daily volume is unknown or whose value is already the vendor's. An item with no value (a quest item, or none
     * with a market price or a sell price) counts nothing.
     *
     * @param  array<int, int>  $items  item id to the quantity the windows held
     * @param  array<int, array{copper: int, from: string}>  $values  the value of each item that has one
     * @param  array<int, int>  $vendor  the sell price of each item
     * @param  array<int, int>  $sold  units sold a day times ten, for the items that have a figure
     * @return array{copper: int, capped: bool, top: int|null} `top` is the item that gave most
     */
    public static function perHour(array $items, float $hours, array $values, array $vendor, array $sold): array
    {
        $total = 0.0;
        $capped = false;
        $top = null;
        $best = 0.0;
        foreach ($items as $id => $quantity) {
            $value = $values[$id] ?? null;
            if ($value === null || $hours <= 0.0) {
                continue;
            }
            $perHour = $quantity / $hours;
            $worth = self::worth($perHour, $value, $vendor[$id] ?? 0, $sold[$id] ?? null, $capped);
            $total += $worth;
            if ($worth > $best) {
                $best = $worth;
                $top = $id;
            }
        }

        return ['copper' => (int) round($total), 'capped' => $capped, 'top' => $top];
    }

    /**
     * @param  array{copper: int, from: string}  $value
     */
    private static function worth(float $perHour, array $value, int $vendor, ?int $sold, bool &$capped): float
    {
        if ($value['from'] === ItemValueSource::Vendor->value) {
            return $perHour * $value['copper'];
        }
        if ($sold === null) {
            return $perHour * $vendor;
        }
        $day = $sold / 10;
        if ($perHour <= $day) {
            return $perHour * $value['copper'];
        }
        $capped = true;

        return $day * $value['copper'] + ($perHour - $day) * $vendor;
    }
}
