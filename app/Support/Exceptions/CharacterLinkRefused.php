<?php

namespace App\Support\Exceptions;

use RuntimeException;

/** Two characters that `LinkCharacters` will not join, with the reason in plain words. */
final class CharacterLinkRefused extends RuntimeException
{
    public static function missing(string $name): self
    {
        return new self("No character is named {$name}.");
    }

    public static function same(string $former, string $current): self
    {
        return new self("{$former} and {$current} are the same character.");
    }

    public static function notOlder(string $former, string $current): self
    {
        return new self("{$former} is not the older character: {$current} was made first. Run the command with the two names swapped.");
    }

    public static function strangers(string $former, string $current): self
    {
        return new self("{$former} and {$current} share no install and no account, so they are not one player's characters.");
    }

    public static function differentGuids(string $former, string $current): self
    {
        return new self("{$former} and {$current} have different game GUIDs, so they are two characters.");
    }

    public static function changed(): self
    {
        return new self('A character was renamed or removed while the link ran. Nothing changed; run the command again.');
    }
}
