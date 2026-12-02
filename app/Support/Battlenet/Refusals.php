<?php

namespace App\Support\Battlenet;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/** A body the code could not read: logged once a day for each part of the API, never with the body itself. */
final class Refusals
{
    public static function key(string $what): string
    {
        return 'battlenet:unreadable:'.$what;
    }

    public static function warn(string $what): void
    {
        if (Cache::add(self::key($what), true, 86400)) {
            Log::warning("Battle.net {$what} could not be read; its shape may have changed.");
        }
    }
}
