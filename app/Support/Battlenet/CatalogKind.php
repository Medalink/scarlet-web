<?php

namespace App\Support\Battlenet;

/** The kinds of name `bnet_catalog` keeps once, for the stored sections and rows that hold only ids. */
enum CatalogKind: string
{
    case Stat = 'stat';
    case Achievement = 'achievement';
    case Title = 'title';
    case Reputation = 'reputation';
    case Profession = 'profession';
    case Item = 'item';
    case Race = 'race';
    case Specialization = 'specialization';
}
