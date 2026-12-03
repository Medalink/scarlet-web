<?php

namespace App\Support\History;

/** Where a moment of a character's history comes from. */
enum HistorySource: string
{
    case Scarlet = 'scarlet';
    case Blizzard = 'blizzard';
    case Snapshot = 'snapshot';
}
