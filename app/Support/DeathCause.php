<?php

namespace App\Support;

use App\Actions\Public\ResolvePlayerName;

/** What a public page says killed a character, or hit it. */
final class DeathCause
{
    public const string WORLD = 'the world';

    /**
     * The world's own cause by name ("Falling"), a player or a creature by its name, `ResolvePlayerName::UNKNOWN` for a pseudonym nothing
     * explained; null when nothing was recorded.
     *
     * @param  array<string, string>  $names  the answer of {@see ResolvePlayerName::handle()}
     */
    public static function name(?string $source, ?string $environmental, array $names = []): ?string
    {
        if ($environmental !== null && $environmental !== '') {
            return ucfirst(strtolower($environmental));
        }
        if ($source === null || $source === '') {
            return null;
        }

        return PlayerNameShape::display($source, $names);
    }
}
