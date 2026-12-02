<?php

namespace App\Support\Fights;

/** The `type` of a `fight_auras` row (docs/ROWS.md, the `fight_*` tables). */
enum AuraType: string
{
    case Buff = 'b';
    case Debuff = 'd';
}
