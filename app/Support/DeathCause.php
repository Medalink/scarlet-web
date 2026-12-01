<?php

namespace App\Support;

use App\Actions\Public\ResolvePlayerName;

/** What a public page may say killed a character, or hit it: never another player's name. */
final class DeathCause
{
    public const string WORLD = 'the world';

    /** The world's own cause by name ("Falling"), another player as `ResolvePlayerName::UNKNOWN`, a creature by its name; null when nothing was recorded. */
    public static function name(?string $kind, ?string $source, ?string $environmental): ?string
    {
        if ($environmental !== null && $environmental !== '') {
            return ucfirst(strtolower($environmental));
        }
        if ($source === null || $source === '') {
            return null;
        }

        return $kind === KillerKind::Player->value || PlayerNameShape::matches($source) ? ResolvePlayerName::UNKNOWN : $source;
    }
}
