<?php

namespace App\Support;

/** What the places of a gathering tab and the items table of a tab sort by. */
enum EarningsSort: string
{
    case Rate = 'rate';
    case Hours = 'hours';
    case Item = 'item';
    case Quantity = 'quantity';
    case Each = 'each';
    case Worth = 'worth';
    case Cost = 'cost';
    case Profit = 'profit';

    /** @return list<self> */
    public static function places(): array
    {
        return [self::Rate, self::Worth, self::Hours];
    }

    /** @return list<self> */
    public static function items(bool $crafting): array
    {
        return $crafting
            ? [self::Item, self::Quantity, self::Each, self::Worth, self::Cost, self::Profit]
            : [self::Item, self::Quantity, self::Each, self::Worth];
    }

    public function label(): string
    {
        return match ($this) {
            self::Rate => 'Gold per hour',
            self::Hours => 'Hours',
            default => ucfirst($this->value),
        };
    }
}
