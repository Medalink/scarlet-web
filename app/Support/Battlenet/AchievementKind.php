<?php

namespace App\Support\Battlenet;

/** What an achievement is about, which decides whether a character's history can claim it (docs/DESIGN.md, History). */
enum AchievementKind: string
{
    case Level = 'level';
    case Skill = 'skill';
    case Zone = 'zone';
    case Dungeons = 'dungeons';
    case Raid = 'raid';
    case Pvp = 'pvp';
    case Reputation = 'reputation';
    case Other = 'other';

    /** The kind a category's own name states, `Other` when it states none. */
    public static function fromCategory(string $category): self
    {
        $name = strtolower($category);
        foreach (self::CATEGORY_WORDS as $word => $kind) {
            if (str_contains($name, $word)) {
                return $kind;
            }
        }

        return self::Other;
    }

    private const array CATEGORY_WORDS = [
        'dungeon' => self::Dungeons,
        'raid' => self::Raid,
        'rank' => self::Pvp,
        'pvp' => self::Pvp,
        'battleground' => self::Pvp,
        'reputation' => self::Reputation,
    ];
}
