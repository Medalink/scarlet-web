<?php

namespace App\View\Pages;

use App\Support\PriceBasis;
use Closure;

/** The two options of the price basis switch, "At the time" and "Current", as the items of x-seg. */
final class PriceSwitch
{
    /**
     * @param  Closure(PriceBasis): string  $href  the address of each option
     * @return list<array{label: string, href: string, on: bool}>
     */
    public static function items(PriceBasis $current, Closure $href): array
    {
        return array_map(fn (PriceBasis $basis): array => ['label' => $basis === PriceBasis::Then ? 'At the time' : 'Current', 'href' => $href($basis), 'on' => $basis === $current], [PriceBasis::Then, PriceBasis::Now]);
    }
}
