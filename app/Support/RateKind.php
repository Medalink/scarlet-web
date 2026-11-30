<?php

namespace App\Support;

/** What a session's rate counts an hour: the experience of a character below the level cap, the gold of one at it. */
enum RateKind: string
{
    case Xp = 'xp';
    case Gold = 'gold';

    public function label(): string
    {
        return match ($this) {
            self::Xp => 'XP an hour',
            self::Gold => 'gold an hour',
        };
    }
}
