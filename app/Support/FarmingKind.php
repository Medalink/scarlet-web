<?php

namespace App\Support;

/** What a row of the farming board is: a creature, an object, a whole zone or the fishing of a zone (docs/DESIGN.md, Market Atlas). */
enum FarmingKind: string
{
    case Creature = 'creature';
    case Object = 'object';
    case Zone = 'zone';
    case Fishing = 'fishing';

    public function label(): string
    {
        return match ($this) {
            self::Creature => 'Creature',
            self::Object => 'Object',
            self::Zone => 'Zone',
            self::Fishing => 'Fishing',
        };
    }

    public function plural(): string
    {
        return match ($this) {
            self::Creature => 'Creatures',
            self::Object => 'Objects',
            self::Zone => 'Zones',
            self::Fishing => 'Fishing',
        };
    }

    /** The page of a source of this kind: a creature, an object, or the zone a zone or fishing row is. */
    public function page(int $id): string
    {
        return match ($this) {
            self::Creature => '/creatures/'.$id,
            self::Object => '/objects/'.$id,
            self::Zone, self::Fishing => '/zones/'.$id,
        };
    }
}
