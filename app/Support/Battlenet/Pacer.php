<?php

namespace App\Support\Battlenet;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;

/**
 * The site's own pace on the API: `scarlet.battlenet.requests_per_second` across every worker, a pause that every
 * call honours after a 429 or a refused token, the count of requests sent in the current UTC hour with a hard ceiling
 * (`requests_per_hour_ceiling`) under Blizzard's own limit, and the requests that queued character reads have reserved
 * against the hour's budget (`requests_per_hour_budget`), which `battlenet:enqueue` plans against.
 */
final class Pacer
{
    private const int KEY_SECONDS = 7200;

    private const int HOUR_SECONDS = 3600;

    public static function pauseKey(): string
    {
        return 'battlenet:pause';
    }

    public static function throttleKey(): string
    {
        return 'battlenet:pace';
    }

    /** The count of requests sent in the current UTC hour; the key lives two hours. */
    public static function budgetKey(): string
    {
        return 'battlenet:requests:'.now()->utc()->format('YmdH');
    }

    /** The hash of character id to `expiry:requests` for each queued character read. */
    public static function reservedKey(): string
    {
        return 'battlenet:reserved';
    }

    /** Counts one request sent to the API in this UTC hour. */
    public function record(): void
    {
        $key = self::budgetKey();
        Redis::set($key, 0, 'EX', self::KEY_SECONDS, 'NX');
        Redis::incr($key);
    }

    public function usedThisHour(): int
    {
        return (int) Redis::get(self::budgetKey());
    }

    /** The requests the hourly budget (`requests_per_hour_budget`) still allows this UTC hour. */
    public function remaining(): int
    {
        return max(0, (int) config('scarlet.battlenet.requests_per_hour_budget') - $this->usedThisHour());
    }

    /** Sets aside the requests a queued character read is expected to send, until it finishes or `retry_minutes` pass. */
    public function reserve(int $characterId, int $requests): void
    {
        Redis::hset(self::reservedKey(), (string) $characterId, (time() + (int) config('scarlet.battlenet.retry_minutes') * 60).':'.$requests);
        Redis::expire(self::reservedKey(), self::KEY_SECONDS);
    }

    /** Gives back what a character read reserved. */
    public function release(int $characterId): void
    {
        Redis::hdel(self::reservedKey(), (string) $characterId);
    }

    /** The requests the queued character reads have reserved; a reservation whose job never ran lapses after `retry_minutes`. */
    public function reserved(): int
    {
        $total = 0;
        $lapsed = [];
        foreach (Redis::hgetall(self::reservedKey()) as $id => $held) {
            [$until, $requests] = array_map('intval', explode(':', (string) $held));
            if ($until <= time()) {
                $lapsed[] = (string) $id;

                continue;
            }
            $total += $requests;
        }
        if ($lapsed !== []) {
            Redis::hdel(self::reservedKey(), ...$lapsed);
        }

        return $total;
    }

    /** @return int|null null when a request may go now, else the seconds to wait before asking */
    public function admit(): ?int
    {
        $left = $this->pausedFor();
        if ($left !== null) {
            return $left;
        }
        if ($this->usedThisHour() >= (int) config('scarlet.battlenet.requests_per_hour_ceiling')) {
            $untilNextHour = self::HOUR_SECONDS - time() % self::HOUR_SECONDS;
            $this->pause($untilNextHour);

            return $untilNextHour;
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
