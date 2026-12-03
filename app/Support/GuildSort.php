<?php

namespace App\Support;

/** The columns of a guild's roster the page sorts by (`?sort=`). */
enum GuildSort: string
{
    case Name = 'name';
    case Level = 'level';
    case Class_ = 'class';
    case Race = 'race';
    case Rank = 'rank';

    /** The column's label. */
    public function label(): string
    {
        return ucfirst($this->value);
    }

    /** Whether the column sorts the largest first when the address names no direction: a level reads from the top. */
    public function descendsFirst(): bool
    {
        return $this === self::Level;
    }
}
