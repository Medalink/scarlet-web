<?php

namespace App\Support;

/** The faction of the character, as `characters.faction` stores it. */
enum FarmingFaction: string
{
    case Alliance = 'alliance';
    case Horde = 'horde';

    public function stored(): string
    {
        return ucfirst($this->value);
    }

    public function label(): string
    {
        return $this->stored();
    }
}
