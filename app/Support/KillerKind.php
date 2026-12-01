<?php

namespace App\Support;

/** What dealt a killing blow: the decoder's `deaths.killer_kind`. */
enum KillerKind: string
{
    case Player = 'p';
    case Creature = 'c';

    /** Not stored: the kind a read gives a death whose killer is the world's own cause, such as falling. */
    case World = 'w';
}
