<?php

namespace App\Support\Compare;

use App\Support\Feat;
use App\View\Format;

/**
 * What the comparator puts side by side: the heading, the unit, which direction is better, how a side's figure is
 * written and the sentence a reader hears for one row. A new figure is a case here and a read in the Actions.
 */
enum Figure: string
{
    case Levels = 'levels';
    case Xp = 'xp';
    case Gold = 'gold';
    case Feats = 'feats';
    case Dungeons = 'dungeons';

    public function label(): string
    {
        return match ($this) {
            self::Levels => 'Played time to reach each level',
            self::Xp => 'Where experience came from',
            self::Gold => 'Gold held at each level',
            self::Feats => 'Feats',
            self::Dungeons => 'Dungeon clears',
        };
    }

    public function better(): Better
    {
        return match ($this) {
            self::Levels, self::Dungeons => Better::Lower,
            self::Gold, self::Feats => Better::Higher,
            self::Xp => Better::Neither,
        };
    }

    /** Whether two classes can be compared on it: it reads from rows that exist for every character of a class. */
    public function inClassMode(): bool
    {
        return $this === self::Levels || $this === self::Xp;
    }

    public function needsEconomy(): bool
    {
        return $this === self::Gold || $this === self::Feats;
    }

    /** The first column's heading in the table of the figure, and what a row is called in a sentence. */
    public function rowName(): string
    {
        return match ($this) {
            self::Levels, self::Gold => 'Level',
            self::Xp => 'Source',
            self::Feats => 'Feat',
            self::Dungeons => 'Dungeon',
        };
    }

    public function format(float $value): string
    {
        return match ($this) {
            self::Levels, self::Dungeons => Format::duration($value),
            self::Xp => Format::percent($value, 1),
            self::Gold => Format::moneyText($value),
            self::Feats => $value >= 1 ? Feat::TIERS[(int) $value - 1] ?? 'none' : 'none',
        };
    }

    /** One side of one row as a sentence. */
    public function reading(string $side, string $at, string $value): string
    {
        return match ($this) {
            self::Levels => "{$side} reached level {$at} after {$value} played",
            self::Xp => "{$side} took {$value} of its experience from {$at}",
            self::Gold => "{$side} held {$value} at level {$at}",
            self::Feats => "{$side} holds {$at} at {$value}",
            self::Dungeons => "{$side} cleared {$at} in {$value}",
        };
    }
}
