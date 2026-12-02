<?php

namespace App\Support\Battlenet;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;

/**
 * The site's own pace on the API: `scarlet.battlenet.requests_per_second` across every worker, and a pause that every
 * call honours after a 429 or a refused token.
 */
final class Pacer
{
    public static function pauseKey(): string
    {
        return 'battlenet:pause';
    }

    public static function throttleKey(): string
    {
        return 'battlenet:pace';
    }

    /** @return int|null null when a request may go now, else the seconds to wait before asking */
    public function admit(): ?int
    {
        $left = $this->pausedFor();
        if ($left !== null) {
            return $left;
        }
        $admitted = Redis::throttle(self::throttleKey())
            ->block((int) config('scarlet.battlenet.pace_wait_seconds'))
            ->allow((int) config('scarlet.battlenet.requests_per_second'))
            ->every(1)
            ->then(fn (): bool => true, fn (): bool => false);

        return $admitted ? null : 1;
    }

    public function pause(int $seconds): void
    {
        Cache::put(self::pauseKey(), time() + $seconds, $seconds);
    }

    /** @return int|null the seconds left of a pause, null when none is running */
    public function pausedFor(): ?int
    {
        $until = Cache::get(self::pauseKey());
        $left = is_numeric($until) ? (int) $until - time() : 0;

        return $left > 0 ? $left : null;
    }
}
