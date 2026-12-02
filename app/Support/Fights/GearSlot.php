<?php

namespace App\Support\Fights;

/** The equipment slots of a loadout's gear, numbered from 1 as the combat log numbers them. */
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
            self::FingerOne, self::FingerTwo => 'Finger',
            self::TrinketOne, self::TrinketTwo => 'Trinket',
            self::MainHand => 'Main hand',
            self::OffHand => 'Off hand',
            default => $this->name,
        };
    }
}
