<?php

namespace App\Support;

/** An equipment slot by the number `G`, `EN` and `GT` lines carry (`character_gear.slot`), and where the character screen draws it. */
enum GearSlot: int
{
    case Head = 1;
    case Neck = 2;
    case Shoulder = 3;
    case Shirt = 4;
    case Chest = 5;
    case Waist = 6;
    case Legs = 7;
    case Feet = 8;
    case Wrist = 9;
    case Hands = 10;
    case FingerOne = 11;
    case FingerTwo = 12;
    case TrinketOne = 13;
    case TrinketTwo = 14;
    case Back = 15;
    case MainHand = 16;
    case OffHand = 17;
    case Ranged = 18;
    case Tabard = 19;

    public function label(): string
    {
        return match ($this) {
            self::Head => 'Head',
            self::Neck => 'Neck',
            self::Shoulder => 'Shoulder',
            self::Shirt => 'Shirt',
            self::Chest => 'Chest',
            self::Waist => 'Waist',
            self::Legs => 'Legs',
            self::Feet => 'Feet',
            self::Wrist => 'Wrist',
            self::Hands => 'Hands',
            self::FingerOne, self::FingerTwo => 'Finger',
            self::TrinketOne, self::TrinketTwo => 'Trinket',
            self::Back => 'Back',
            self::MainHand => 'Main hand',
            self::OffHand => 'Off hand',
            self::Ranged => 'Ranged',
            self::Tabard => 'Tabard',
        };
    }

    /** @return list<self> the left column of the character screen, top to bottom */
    public static function left(): array
    {
        return [self::Head, self::Neck, self::Shoulder, self::Back, self::Chest, self::Shirt, self::Tabard, self::Wrist];
    }

    /** @return list<self> the right column */
    public static function right(): array
    {
        return [self::Hands, self::Waist, self::Legs, self::Feet, self::FingerOne, self::FingerTwo, self::TrinketOne, self::TrinketTwo];
    }

    /** @return list<self> the row under the centre */
    public static function weapons(): array
    {
        return [self::MainHand, self::OffHand, self::Ranged];
    }

    /** The slot of a Blizzard slot type: `MAIN_HAND` is `MainHand`, `FINGER_1` is `FingerOne`. */
    public static function fromBattlenet(string $type): ?self
    {
        foreach (self::cases() as $case) {
            $snake = strtoupper((string) preg_replace('/(?<!^)[A-Z]/', '_$0', $case->name));
            if (str_replace(['_ONE', '_TWO'], ['_1', '_2'], $snake) === $type) {
                return $case;
            }
        }

        return null;
    }
}
