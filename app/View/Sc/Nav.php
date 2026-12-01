<?php

namespace App\View\Sc;

final class Nav
{
    /** Header links in order: key => [label, path]. */
    public const array LINKS = [
        'stats' => ['Stats', '/stats'],
        'feats' => ['Feats', '/feats'],
        'leaderboards' => ['Leaderboards', '/leaderboards'],
        'map' => ['Map', '/map'],
        'dungeons' => ['Dungeons', '/dungeons'],
        'loot' => ['Loot', '/loot'],
        'atlas' => ['Atlas', '/atlas'],
        'professions' => ['Professions', '/professions'],
        'talents' => ['Talents', '/talents'],
        'camps' => ['Camps', '/camps'],
    ];
}
