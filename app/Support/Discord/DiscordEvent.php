<?php

namespace App\Support\Discord;

/** The kinds of milestone a webhook can be told about. The value is what a webhook's `events` column stores. */
enum DiscordEvent: string
{
    case Level = 'level';
    case Feat = 'feat';
    case Dungeon = 'dungeon';
    case HardcoreDeath = 'hardcore_death';

    /** The levels that announce. */
    public const array LEVELS = [40, 50, 60];

    /** The feat tiers that announce: Legendary and Scarlet, the two top tiers. */
    public const array FEAT_TIERS = [4, 5];

    public function label(): string
    {
        return match ($this) {
            self::Level => 'Level 40, 50 and 60',
            self::Feat => 'Gold and Scarlet feats',
            self::Dungeon => 'Dungeon personal bests',
            self::HardcoreDeath => 'Hardcore deaths',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $event): string => $event->value, self::cases());
    }
}
