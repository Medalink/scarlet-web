<?php

namespace App\View\Pages;

use App\Support\Profession;

/** The links between the pages of the professions, and on a player's own pages the camps page beside them. */
final class Trades
{
    public const string CAMPS = 'camps';

    public const string FARMING = 'farming';

    public const string CRAFTING = 'crafting';

    /**
     * The links of the market pages and back to the professions.
     *
     * @param  string  $current  `FARMING` or `CRAFTING`
     * @param  string  $query  the query carried to the other market page, `?ruleset=...` or empty
     * @return list<array{label: string, href: string, current: bool}>
     */
    public static function market(string $current, string $query = ''): array
    {
        return [
            ['label' => 'Farming', 'href' => '/market/farming'.$query, 'current' => $current === self::FARMING],
            ['label' => 'Crafting', 'href' => '/market/crafting'.$query, 'current' => $current === self::CRAFTING],
            ['label' => 'Professions', 'href' => '/professions'.$query, 'current' => false],
        ];
    }

    /**
     * @param  string  $current  a profession's slug, or `CAMPS`
     * @param  string  $query  the ruleset and server of the page, `?ruleset=...` or empty, carried to every link
     * @return list<array{label: string, href: string, current: bool}>
     */
    public static function of(string $current, string $query, bool $own): array
    {
        $trades = array_map(
            fn (Profession $profession): array => ['label' => $profession->value, 'href' => '/professions/'.$profession->slug().$query, 'current' => $profession->slug() === $current],
            Profession::withPages(),
        );
        if ($own) {
            $trades[] = ['label' => 'Camps', 'href' => '/camps'.$query, 'current' => $current === self::CAMPS];
        }

        return $trades;
    }
}
