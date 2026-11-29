<?php

namespace App\Support;

use App\Support\Exceptions\ApiException;

/** The sessions the server accepts: from the first release of the game's era to a day past the server's clock. */
final class SessionWindow
{
    /**
     * @param  iterable<array{id: string, session: int}>  $parts
     */
    public static function assertContains(iterable $parts): void
    {
        $min = (int) config('scarlet.ingest.session_min');
        $max = time() + (int) config('scarlet.ingest.session_future');
        foreach ($parts as $part) {
            if ($part['session'] < $min || $part['session'] > $max) {
                throw ApiException::invalidRequest("part {$part['id']} has a session outside the accepted window.", ['parts.'.$part['id'] => ["A session between {$min} and {$max} (epoch seconds)."]]);
            }
        }
    }
}
