<?php

namespace App\Support\Fights;

/** The `kind` of a `fight_actions` row (docs/ROWS.md, the `fight_*` tables). */
enum ActionKind: string
{
    case Interrupt = 'i';
    case Dispel = 'x';
    case Steal = 's';
    case Resurrect = 'r';
}
