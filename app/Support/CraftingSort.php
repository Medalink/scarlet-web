<?php

namespace App\Support;

/** The order of the crafting matrix, best first. */
enum CraftingSort: string
{
    case Profit = 'profit';
    case Margin = 'margin';
    case Volume = 'volume';

    public function label(): string
    {
        return match ($this) {
            self::Profit => 'Profit',
            self::Margin => 'Margin',
            self::Volume => 'Sold a day',
        };
    }
}
