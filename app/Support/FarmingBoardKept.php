<?php

namespace App\Support;

use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Facades\Cache;

/**
 * Where the ranked board of a filter reading is kept: the rows, every kind of them, and `at`, the second they were ranked.
 * The board is kept flat with `at` beside its rows, so a release that reads the key as the board itself still reads it,
 * and a payload with no `at` is read as ranked long ago.
 *
 * @phpstan-type Totals array{windows: int, seconds: float, characters: int, first_at: string, last_at: string}
 * @phpstan-type Ranked array{rows: list<array<string, mixed>>, totals: array<string, Totals|null>, scanned_at: string|null}
 * @phpstan-type Stored array{rows?: list<array<string, mixed>>, totals?: array<string, Totals|null>, scanned_at?: string|null, at?: int}
 */
final class FarmingBoardKept
{
    /** A board is served stale for this many times `scarlet.farming_cache_seconds`, while it is ranked again. */
    private const int STALE_FACTOR = 6;

    /** @return array{at: int, board: Ranked}|null */
    public static function get(FarmingFilter $filter): ?array
    {
        /** @var Stored|null $kept */
        $kept = Cache::get(self::key($filter));
        if (! is_array($kept) || ! isset($kept['rows'], $kept['totals'])) {
            return null;
        }

        return ['at' => $kept['at'] ?? 0, 'board' => ['rows' => $kept['rows'], 'totals' => $kept['totals'], 'scanned_at' => $kept['scanned_at'] ?? null]];
    }

    /** @param  Ranked  $board */
    public static function put(FarmingFilter $filter, array $board): void
    {
        Cache::put(self::key($filter), [...$board, 'at' => time()], (int) config('scarlet.farming_cache_seconds') * self::STALE_FACTOR);
    }

    public static function lock(FarmingFilter $filter, int $seconds): Lock
    {
        return Cache::lock(self::lockKey($filter), $seconds);
    }

    private static function lockKey(FarmingFilter $filter): string
    {
        return 'market-farming-build:'.$filter->reading();
    }

    private static function key(FarmingFilter $filter): string
    {
        return 'market-farming:'.$filter->reading();
    }
}
