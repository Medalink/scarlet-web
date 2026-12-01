<?php

namespace App\Support;

use App\View\Format;

/** The weekly spotlights above the boards of `/leaderboards`: what each is called, what its value counts and how the value reads. */
enum Spotlight: string
{
    case CleanestTo20 = 'cleanest-to-20';
    case FastestClear = 'fastest-clear';
    case BestFishingHour = 'best-fishing-hour';
    case MostCampBenefits = 'most-camp-benefits';

    /** Characters a spotlight lists. */
    public const int PLACES = 5;

    public function label(): string
    {
        return match ($this) {
            self::CleanestTo20 => 'Cleanest 1 to 20',
            self::FastestClear => 'Fastest dungeon clear',
            self::BestFishingHour => 'Best fishing hour',
            self::MostCampBenefits => 'Most Camp Benefits',
        };
    }

    /** What the spotlight ranks, in one sentence. */
    public function rule(): string
    {
        return match ($this) {
            self::CleanestTo20 => 'Reached level 20 this week with no death at levels 1 to 19. Fastest played time wins.',
            self::FastestClear => 'The fastest run this week that killed a boss.',
            self::BestFishingHour => 'The most fish caught in one clock hour this week.',
            self::MostCampBenefits => 'The most Camp Benefits gained this week.',
        };
    }

    /** What the value counts, after the number; empty for a time. */
    public function unit(): string
    {
        return match ($this) {
            self::CleanestTo20, self::FastestClear => '',
            self::BestFishingHour => 'fish',
            self::MostCampBenefits => 'gained',
        };
    }

    public function format(int|float $value): string
    {
        return match ($this) {
            self::CleanestTo20, self::FastestClear => Format::exact($value),
            self::BestFishingHour, self::MostCampBenefits => Format::number($value),
        };
    }
}
