<?php

namespace App\Support\Discord;

/** A fact is announced only while its session is recent, so a re-decode of old play posts no history. A fact with no session is never fresh. */
final class FactAge
{
    public static function fresh(?int $sessionStart): bool
    {
        if ($sessionStart === null) {
            return false;
        }

        return $sessionStart >= now()->subHours((int) config('scarlet.discord.max_age_hours'))->getTimestamp();
    }
}
