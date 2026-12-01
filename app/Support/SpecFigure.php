<?php

namespace App\Support;

use App\View\Format;

/**
 * The figures of Spec Reality Check: the heading, how a value is written and what its n counts. A new figure is a
 * case here and a read in App\Actions\Public\SpecReality.
 */
enum SpecFigure: string
{
    case Pace = 'pace';
    case Deaths = 'deaths';
    case Damage = 'damage';
    case PlayStyle = 'play-style';

    public function label(): string
    {
        return match ($this) {
            self::Pace => 'Median time to level',
            self::Deaths => 'Deaths an hour',
            self::Damage => 'Median damage a second',
            self::PlayStyle => 'Time in dungeons',
        };
    }

    public function format(float $value): string
    {
        return match ($this) {
            self::Pace => Format::duration($value),
            self::Deaths => Format::number($value, 2),
            self::Damage => Format::number($value, 1),
            self::PlayStyle => Format::percent($value),
        };
    }

    /** The n of a value, with what it counts. */
    public function n(int|float $n): string
    {
        return match ($this) {
            self::Pace => Format::count($n, 'level-up'),
            self::Deaths, self::PlayStyle => Format::count($n, 'hour'),
            self::Damage => Format::count($n, 'fight'),
        };
    }
}
