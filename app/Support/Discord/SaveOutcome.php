<?php

namespace App\Support\Discord;

/** What saving a webhook slot of /account came to. */
enum SaveOutcome: string
{
    case Saved = 'saved';
    case BadUrl = 'bad-url';
    case NoUrl = 'no-url';
}
