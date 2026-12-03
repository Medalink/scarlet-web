<?php

namespace App\Models;

/** The faction of a market cell, as `markets.faction` stores it. Blackwater's auction houses serve both factions and sit in a `neutral` cell. */
enum MarketFaction: string
{
    case Alliance = 'alliance';
    case Horde = 'horde';
    case Neutral = 'neutral';

    /** The faction an auction house's name says; null for a name this code has no faction for. */
    public static function fromHouseName(string $name): ?self
    {
        $name = strtolower($name);

        return match (true) {
            str_contains($name, self::Alliance->value) => self::Alliance,
            str_contains($name, self::Horde->value) => self::Horde,
            str_contains($name, 'blackwater') => self::Neutral,
            default => null,
        };
    }
}
