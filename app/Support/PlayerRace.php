<?php

namespace App\Support;

/** The playable races of WoW Forever by Blizzard's race id, from its playable-race index, as the Battle.net profile and guild roster carry it. */
enum PlayerRace: int
{
    case Human = 1;
    case Orc = 2;
    case Dwarf = 3;
    case NightElf = 4;
    case Undead = 5;
    case Tauren = 6;
    case Gnome = 7;
    case Troll = 8;
    case HighOrderSkyborne = 95;
    case WindshaperSkyborne = 96;

    /** The race as the game names it: "Night Elf". */
    public function label(): string
    {
        return match ($this) {
            self::NightElf => 'Night Elf',
            self::HighOrderSkyborne => 'High Order Skyborne',
            self::WindshaperSkyborne => 'Windshaper Skyborne',
            default => $this->name,
        };
    }
}
