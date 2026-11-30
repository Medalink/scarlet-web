<?php

namespace App\Support\Recap;

use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * The runs of an account as the app's Sessions view shows them: the pieces of several characters numbered together, in order of `(session_start, end, character_id)`.
 * A piece joins the run before it when it starts at most `Runs::GAP_SECONDS` after the latest end so far, whoever played it. A run depends only on the pieces before
 * it, so a cursor drops the later pieces before numbering.
 */
final class AccountRuns
{
    /**
     * The runs of at least `$minPlayedMs` played, newest first, whose first start is before `$before` when it is given. A piece is `character` (an id), `start`, `end` (seconds) and `played_ms`.
     *
     * @param  list<int>  $characters
     * @return list<array{start: int, end: int, pieces: non-empty-list<array{character: int, start: int, end: int, played_ms: int}>}>
     */
    public static function newest(array $characters, ?int $before, int $limit, int $minPlayedMs): array
    {
        if ($characters === []) {
            return [];
        }
        $rows = DB::select(
            self::numbered().' select character_id, session_start, floor(end_s)::bigint as end_s, played_ms, run from numbered where run in ('
            .'select run from numbered group by run having sum(played_ms) >= ? order by min(session_start) desc limit ?) order by session_start, end_s, character_id',
            ['{'.implode(',', $characters).'}', $before ?? PHP_INT_MAX, Runs::GAP_SECONDS, $minPlayedMs, $limit],
        );

        $byRun = [];
        foreach ($rows as $row) {
            $byRun[(int) $row->run][] = self::piece($row);
        }
        krsort($byRun);

        return array_values(array_map(fn (array $pieces): array => [
            'start' => $pieces[0]['start'],
            'end' => max(array_column($pieces, 'end')),
            'pieces' => $pieces,
        ], $byRun));
    }

    /** @return array{character: int, start: int, end: int, played_ms: int} */
    private static function piece(stdClass $row): array
    {
        return ['character' => (int) $row->character_id, 'start' => (int) $row->session_start, 'end' => (int) $row->end_s, 'played_ms' => (int) $row->played_ms];
    }

    private static function numbered(): string
    {
        return <<<'SQL'
            with ends as (
                select character_id, session_start, played_ms, extract(epoch from end_at) as end_s
                from sessions where character_id = any(?::bigint[]) and session_start < ?
            ), numbered as (
                select character_id, session_start, played_ms, end_s, count(*) filter (where since_end is null or since_end > ?) over (order by session_start, end_s, character_id) as run
                from (
                    select character_id, session_start, played_ms, end_s,
                           session_start - max(end_s) over (order by session_start, end_s, character_id rows between unbounded preceding and 1 preceding) as since_end
                    from ends
                ) marked
            )
            SQL;
    }
}
