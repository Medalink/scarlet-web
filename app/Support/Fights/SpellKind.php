<?php

namespace App\Support\Fights;

/** The `kind` of a `fight_spells` row (docs/ROWS.md, the `fight_*` tables). */
enum SpellKind: string
{
    case Damage = 'd';
    case Healing = 'h';
    case Absorb = 'a';
    case Taken = 't';
    case Cast = 'c';
}
