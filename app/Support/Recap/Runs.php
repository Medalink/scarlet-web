<?php

namespace App\Support\Recap;

use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * The runs of one character, as the app shows its sessions: a piece (a row of `sessions`) joins the run before it when it starts at most `GAP_SECONDS` after the
 * latest end so far. A run never spans characters and is read over the character's whole history, so a run's address is its first piece's start. Nothing is stored:
 * the nested windows below number the pieces, and `sessions` is read by its unique index on `(character_id, session_start)`.
 */
final class Runs
{
    public const int GAP_SECONDS = 300;

    /**
     * The starts of the pieces of the run that holds the piece starting at `$start`, oldest first.
     *
     * @return non-empty-list<int>|null null when the character has no piece that starts at `$start`
     */
    public static function holding(int $character, int $start): ?array
    {
        $rows = DB::select(self::numbered().' select session_start from numbered where run = (select run from numbered where session_start = ?) order by session_start', [...self::bindings($character), $start]);

        $starts = array_values(array_map(fn (stdClass $row): int => (int) $row->session_start, $rows));

        return $starts === [] ? null : $starts;
    }

    /**
     * The runs of at least `$minPlayedMs` played, newest first, whose first start is before `$before` when it is given.
     *
     * @return list<array{start: int, starts: non-empty-list<int>, played_ms: int}>
     */
    public static function newest(int $character, ?int $before, int $limit, int $minPlayedMs): array
    {
        $rows = DB::select(
            self::numbered().' select min(session_start) as first, string_agg(session_start::text, \',\' order by session_start) as starts, sum(played_ms) as played_ms from numbered group by run '
            .'having sum(played_ms) >= ? and min(session_start) < coalesce(?, 9223372036854775807) order by first desc limit ?',
            [...self::bindings($character), $minPlayedMs, $before, $limit],
        );

        return array_values(array_map(fn (stdClass $row): array => [
            'start' => (int) $row->first,
            'starts' => array_map(fn (string $start): int => (int) $start, explode(',', (string) $row->starts)),
            'played_ms' => (int) $row->played_ms,
        ], $rows));
    }

    /** The first start of the nearest run before or after the run that starts at `$runStart`, with at least `$minPlayedMs` played. */
    public static function neighbour(int $character, int $runStart, bool $later, int $minPlayedMs): ?int
    {
        $found = DB::selectOne(
            self::numbered().' select min(session_start) as first from numbered group by run having sum(played_ms) >= ? and min(session_start) '.($later ? '>' : '<').' ? '
            .'order by first '.($later ? 'asc' : 'desc').' limit 1',
            [...self::bindings($character), $minPlayedMs, $runStart],
        );

        return $found === null ? null : (int) $found->first;
    }

    /** How many runs of the character have at least `$minPlayedMs` played. */
    public static function count(int $character, int $minPlayedMs): int
    {
        return (int) DB::scalar(self::numbered().' select count(*) from (select 1 from numbered group by run having sum(played_ms) >= ?) kept', [...self::bindings($character), $minPlayedMs]);
    }

    /** @return list<int> */
    private static function bindings(int $character): array
    {
        return [$character, self::GAP_SECONDS];
    }

    private static function numbered(): string
    {
        return <<<'SQL'
            with ends as (
                select session_start, played_ms, extract(epoch from coalesce(end_at, to_timestamp(session_start + played_ms / 1000.0))) as end_s
                from sessions where character_id = ?
            ), numbered as (
                select session_start, played_ms, count(*) filter (where since_end is null or since_end > ?) over (order by session_start) as run
                from (
                    select session_start, played_ms, session_start - max(end_s) over (order by session_start rows between unbounded preceding and 1 preceding) as since_end
                    from ends
                ) marked
            )
            SQL;
    }
}
