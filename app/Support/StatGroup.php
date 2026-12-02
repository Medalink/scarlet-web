<?php

namespace App\Support;

/** A block of the character screen's stats, in the order the game draws them. */
enum StatGroup: string
{
    case Base = 'Base';
    case Melee = 'Melee';
    case Ranged = 'Ranged';
    case Spell = 'Spell';
    case Defenses = 'Defenses';
    case Resistances = 'Resistances';
}
