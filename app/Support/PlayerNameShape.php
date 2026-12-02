<?php

namespace App\Support;

use App\Actions\Public\ResolvePlayerName;

/**
 * What a player's name looks like. WoW Forever names are `First-Last`. Parts stored before the app stopped
 * pseudonymising hold a `~` pseudonym for another player's name (docs/DESIGN.md, Other players' names).
 */
final class PlayerNameShape
{
    public const string NAME = "/^[A-Z][a-z']+-[A-Z][a-z']+$/";

    public const string PSEUDONYM = '/^~[a-z2-7]{10}$/';

    public static function matches(string $text): bool
    {
        return preg_match(self::NAME, $text) === 1 || preg_match(self::PSEUDONYM, $text) === 1;
    }

    /** A `~` pseudonym the app wrote for another player's name. */
    public static function isPseudonym(string $text): bool
    {
        return preg_match(self::PSEUDONYM, $text) === 1;
    }

    /**
     * A player as a page shows it: a name as the game gave it, or the name behind a pseudonym, and `UNKNOWN` for a name
     * its player hid ({@see HiddenPlayers}).
     *
     * @param  array<string, string>  $names  the answer of {@see ResolvePlayerName::handle()}
     */
    public static function display(string $text, array $names): string
    {
        $name = self::isPseudonym($text) ? ($names[$text] ?? ResolvePlayerName::UNKNOWN) : $text;

        return app(HiddenPlayers::class)->shown($name);
    }
}
