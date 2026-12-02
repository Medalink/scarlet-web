<?php

namespace App\Support\Battlenet;

/** The kinds of name `bnet_catalog` keeps once, for the stored sections that hold only ids. */
enum CatalogKind: string
{
    case Stat = 'stat';
    case Achievement = 'achievement';
    case Title = 'title';
    case Reputation = 'reputation';
}
