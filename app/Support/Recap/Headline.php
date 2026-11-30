<?php

namespace App\Support\Recap;

use App\Support\MovementMode;
use App\Support\SessionTitle;
use Illuminate\Support\Facades\DB;

/** The titles of runs from the rows alone, as BuildRecap sets them, without building the recaps: what a list of sessions needs. */
final class Headline
{
    /**
     * Four queries for all the runs of one character.
     *
     * @param  list<array{start: int, starts: non-empty-list<int>, level: array{0: int, 1: int}, quests: int|null, kills: int|null, played_ms: int}>  $runs  each run's first start, the starts of its pieces, its levels, its quests and kills added up, and its played time
     * @return array<int, array{rule: string, text: string}> the title of each run, by its first start
     */
    public static function titles(int $character, array $runs): array
    {
        return array_map(fn (array $read): array => $read['title'], self::read($character, $runs));
    }

    /**
     * `titles()` with the zones of each run, which it reads on the way.
     *
     * @param  list<array{start: int, starts: non-empty-list<int>, level: array{0: int, 1: int}, quests: int|null, kills: int|null, played_ms: int}>  $runs
     * @return array<int, array{title: array{rule: string, text: string}, stretches: array{zone: string, dungeon: array{name: string, runs: int}|null, zones: list<array{name: string, at: int, secs: int}>}}> by each run's first start
     */
    public static function read(int $character, array $runs): array
    {
        $pieces = array_column($runs, 'starts', 'start');
        $stretches = Stretches::readMany($character, $pieces);
        $gathered = Counters::gatheredMany($character, $pieces);
        $yards = DB::table('movement_stretches')->where('character_id', $character)->whereIn('session_start', array_merge(...array_values($pieces)))
            ->whereIn('mode', [MovementMode::Run->value, MovementMode::Walk->value, MovementMode::Mount->value, MovementMode::Swim->value])
            ->selectRaw('session_start, sum(yards) as yards')->groupBy('session_start')->pluck('yards', 'session_start');

        $out = [];
        foreach ($runs as $run) {
            $start = $run['start'];
            $out[$start] = [
                'title' => SessionTitle::make(
                    $run['level'],
                    $stretches[$start]['zone'],
                    $stretches[$start]['dungeon'],
                    (int) $run['quests'],
                    (int) $run['kills'],
                    $gathered[$start] ?? [],
                    array_sum(array_map(fn (int $piece): int => (int) ($yards[$piece] ?? 0), $run['starts'])) / 1760,
                    count(array_unique(array_column($stretches[$start]['zones'], 'name'))),
                    intdiv($run['played_ms'], 1000),
                ),
                'stretches' => $stretches[$start],
            ];
        }

        return $out;
    }
}
