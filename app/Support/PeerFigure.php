<?php

namespace App\Support;

use App\Actions\Rollups\RebuildCharacterRates;

/** The figures of the strip that sets a character against the plausible characters of its class, ruleset and ten levels (`character_rates_bracket`), in the order the strip draws them. */
enum PeerFigure
{
    case Pace;
    case Survival;
    case Work;

    /** The metric of `character_rates_bracket` that holds the figure's percentiles. */
    public function metric(): string
    {
        return match ($this) {
            self::Pace => RebuildCharacterRates::LEVEL,
            self::Survival => RebuildCharacterRates::DEATHS,
            self::Work => RebuildCharacterRates::WORK,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Pace => 'Time a level',
            self::Survival => 'Deaths an hour',
            self::Work => 'Crafts and gathers an hour',
        };
    }

    /** The unit written after the figure's value. */
    public function unit(): string
    {
        return match ($this) {
            self::Pace => ' hours',
            self::Survival, self::Work => '',
        };
    }

    public function decimals(): int
    {
        return match ($this) {
            self::Pace => 1,
            self::Survival => 2,
            self::Work => 1,
        };
    }

    /** Whether a smaller value is the better one. */
    public function lowerIsBetter(): bool
    {
        return $this !== self::Work;
    }

    /** The words before "N% of mages". */
    public function better(): string
    {
        return match ($this) {
            self::Pace => 'Faster than',
            self::Survival => 'Fewer deaths than',
            self::Work => 'More output than',
        };
    }

    /** Who the peers are, when the group is narrower than every character of the class. */
    public function peers(): string
    {
        return match ($this) {
            self::Work => 'who craft or gather',
            default => '',
        };
    }
}
