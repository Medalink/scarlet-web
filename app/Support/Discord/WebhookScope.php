<?php

namespace App\Support\Discord;

/** Where a webhook posts: the player's own channel or their guild's. */
enum WebhookScope: string
{
    case Personal = 'personal';
    case Guild = 'guild';

    public function label(): string
    {
        return match ($this) {
            self::Personal => 'Personal',
            self::Guild => 'Guild',
        };
    }
}
