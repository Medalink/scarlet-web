<?php

namespace App\Support;

/** The kind of instance a play span or dungeon run was inside (`instance_type`, docs/ROWS.md). */
enum InstanceType: string
{
    case None = 'none';
    case Party = 'party';
    case Raid = 'raid';
    case Scenario = 'scenario';
    case Pvp = 'pvp';
    case Arena = 'arena';

    /**
     * The kinds of a dungeon or a raid, the time Spec Reality Check calls inside.
     *
     * @return list<string>
     */
    public static function inside(): array
    {
        return [self::Party->value, self::Raid->value, self::Scenario->value];
    }
}
