<?php

namespace App\Support\Battlenet;

/** Where a fact about a character can come from. Sources the site does not hold yet (the addon, the combat log) are not cases. */
enum FactSource: string
{
    case Battlenet = 'battlenet';
    case Claim = 'claim';
}
