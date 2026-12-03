<?php

namespace App\Support;

/** The nine playable classes: the value is `characters.class` and the class name of the client's `S` line. */
enum PlayerClass: string
{
    case Warrior = 'WARRIOR';
    case Paladin = 'PALADIN';
    case Hunter = 'HUNTER';
    case Rogue = 'ROGUE';
    case Priest = 'PRIEST';
    case Shaman = 'SHAMAN';
    case Mage = 'MAGE';
    case Warlock = 'WARLOCK';
    case Druid = 'DRUID';

    /** The class of Blizzard's class id, null for an id that is no playable class here. */
    public static function fromBattlenet(int $id): ?self
    {
        return match ($id) {
            1 => self::Warrior,
            2 => self::Paladin,
            3 => self::Hunter,
            4 => self::Rogue,
            5 => self::Priest,
            7 => self::Shaman,
            8 => self::Mage,
            9 => self::Warlock,
            11 => self::Druid,
            default => null,
        };
    }

    /** The class as a player writes it: "Warlock". */
    public function label(): string
    {
        return ucfirst($this->slug());
    }

    /** The class's slug in a page address: `warlock`. */
    public function slug(): string
    {
        return strtolower($this->value);
    }

    /** The scene of the class page's head. */
    public function scene(): Scene
    {
        return Scene::from($this->slug());
    }

    /** The bit of the class in the client's `SkillRaceClassInfo` and `TalentTab` ClassMask columns. */
    public function bit(): int
    {
        return match ($this) {
            self::Warrior => 1,
            self::Paladin => 2,
            self::Hunter => 4,
            self::Rogue => 8,
            self::Priest => 16,
            self::Shaman => 64,
            self::Mage => 128,
            self::Warlock => 256,
            self::Druid => 1024,
        };
    }
}
