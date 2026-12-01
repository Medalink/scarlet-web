<?php

namespace App\Support;

/** The order of the farming board. */
enum FarmingSort: string
{
    case Rate = 'rate';
    case Windows = 'windows';
    case Hours = 'hours';

    public function label(): string
    {
        return match ($this) {
            self::Rate => 'Gold an hour',
            self::Windows => 'Windows',
            self::Hours => 'Hours',
        };
    }
}
