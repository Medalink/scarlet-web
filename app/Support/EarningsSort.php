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
    case Change = 'change';

    /** @return list<self> */
    public static function places(): array
    {
        return [self::Rate, self::Worth, self::Hours];
    }

    /** @return list<self> */
    public static function items(bool $crafting): array
    {
        return $crafting
            ? [self::Item, self::Quantity, self::Each, self::Change, self::Worth, self::Cost, self::Profit]
            : [self::Item, self::Quantity, self::Each, self::Change, self::Worth];
    }

    /** The name of a column of the items table. */
    public function label(): string
    {
        return $this === self::Change ? 'Price change' : ucfirst($this->value);
    }

    /** The name of the sort of the places, on the earnings page and on the map. */
    public function placeLabel(): string
    {
        return match ($this) {
            self::Rate => 'Gold per hour',
            self::Worth => 'Total gold',
            self::Hours => 'Time spent',
            default => $this->label(),
        };
    }

    /** The heading of a list of places in this order. */
    public function placeHeading(): string
    {
        return 'Places by '.lcfirst($this->placeLabel());
    }
}
