<?php

namespace App\Actions\Sessions;

use App\Models\Character;
use App\Support\Recap\Headline;
use App\Support\Recap\Runs;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

/** Up to `$limit` sessions of one character, newest first, each a run of pieces with its title. `$after` is the start of the oldest run of the page before. */
class ListCharacterSessions
{
    /**
     * @return array{sessions: list<array<string, mixed>>, next: string|null}
     */
    public function handle(Character $character, ?int $after, int $limit): array
    {
        $runs = Runs::newest($character->id, $after, $limit + 1, ShowSession::MIN_PLAYED_MS);
        $page = array_slice($runs, 0, $limit);
        $pieces = DB::table('sessions')->where('character_id', $character->id)->whereIn('session_start', array_merge(...array_column($page, 'starts')))
            ->orderBy('session_start')->get(['session_start', 'end_at', 'played_ms', 'level_start', 'level_end', 'kills', 'quests_done', 'deaths', 'xp_total'])->keyBy('session_start');
        $summaries = array_map(fn (array $run): array => self::summary($run, $pieces), $page);
        $titles = Headline::titles($character->id, $summaries);
        $sessions = array_map(fn (array $run): array => [
            'start' => $run['start'],
            'end' => $run['end'],
            'played' => intdiv($run['played_ms'], 1000),
            'level' => $run['level'],
            'title' => $titles[$run['start']],
            'kills' => $run['kills'],
            'quests' => $run['quests'],
            'deaths' => $run['deaths'],
            'xp' => $run['xp'],
        ], $summaries);

        return ['sessions' => $sessions, 'next' => count($runs) > $limit ? (string) $sessions[count($sessions) - 1]['start'] : null];
    }

    /**
     * @param  array{start: int, starts: non-empty-list<int>, played_ms: int}  $run
     * @param  Collection<int, stdClass>  $pieces  the rows of `sessions` by `session_start`
     * @return array{start: int, starts: non-empty-list<int>, played_ms: int, end: int, level: array{0: int, 1: int}, kills: int|null, quests: int|null, deaths: int|null, xp: int|null}
     */
    private static function summary(array $run, Collection $pieces): array
    {
        $rows = $pieces->only($run['starts'])->values();
        $first = (int) $rows->first()?->level_start;

        return [
            ...$run,
            'end' => (int) $rows->map(fn (stdClass $row): int => $row->end_at === null ? (int) $row->session_start + intdiv((int) $row->played_ms, 1000) : (int) strtotime((string) $row->end_at))->max(),
            'level' => [$first, max($first, (int) $rows->max('level_end'))],
            'kills' => self::sum($rows, 'kills'),
            'quests' => self::sum($rows, 'quests_done'),
            'deaths' => self::sum($rows, 'deaths'),
            'xp' => self::sum($rows, 'xp_total'),
        ];
    }

    /**
     * @param  Collection<int, stdClass>  $rows
     * @return int|null null when no piece shared the group the column comes from
     */
    private static function sum(Collection $rows, string $column): ?int
    {
        $shared = $rows->whereNotNull($column);

        return $shared->isEmpty() ? null : (int) $shared->sum($column);
    }
}
