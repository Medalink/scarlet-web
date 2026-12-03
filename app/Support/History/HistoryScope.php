<?php

namespace App\Support\History;

/** Whom a moment belongs to: the character, or only the Battle.net account it was earned on. */
enum HistoryScope: string
{
    case Character = 'character';
    case Account = 'account';
}
