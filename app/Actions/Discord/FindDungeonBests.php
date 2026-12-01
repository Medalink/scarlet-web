<?php

namespace App\Actions\Discord;

use App\Events\DungeonBestSet;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class FindDungeonBests
{
    /**
     * The personal bests a decoded session set. A run is the pieces `MergedRuns` joins: a piece that continues the one
     * before it belongs to the same run. A run is a best when it is finished (its last piece did not end with the
     * session, or a later run followed), killed at least one boss and as many as the character's most there, and took
     * less time than every earlier run that killed as many. A first run at an instance, and a run that killed more bosses
     * than any before it, has nothing to beat. The fastest best of each instance is returned.
     *
     * @return list<DungeonBestSet>
     */
    public function handle(int $characterId, int $sessionStart): array
    {
        $instances = DB::table('dungeon_runs')->where('character_id', $characterId)->where('session_start', $sessionStart)
            ->where('counted', true)->distinct()->pluck('instance_id')->map(fn (mixed $id): int => (int) $id)->values()->all();
        if ($instances === []) {
            return [];
        }

        $bests = [];
        foreach ($this->runs($characterId, $instances, $sessionStart) as $instance => $runs) {
            $best = $this->best($runs);
            if ($best !== null) {
                $bests[] = new DungeonBestSet(
                    $characterId,
                    (int) $instance,
                    $best['run']['name'],
                    $best['run']['at'],
                    (int) round($best['run']['inside'] / 1000),
                    (int) round($best['beat'] / 1000),
                    $best['run']['bosses'],
                    $best['run']['deaths'],
                    $sessionStart,
                );
            }
        }

        return $bests;
    }

    /**
     * @param  array<int, int>  $instances
     * @return array<int, list<array{name: string|null, at: int, inside: int, bosses: int, deaths: int, open: bool, touched: bool}>> the character's runs at each instance, oldest first
     */
    private function runs(int $characterId, array $instances, int $sessionStart): array
    {
        $pieces = DB::table('dungeon_runs')->where('character_id', $characterId)->where('counted', true)->whereIn('instance_id', $instances)
            ->orderBy('at')->orderBy('run_index')
            ->get(['instance_id', 'name', 'at', 'inside_ms', 'bosses', 'deaths', 'session_start', 'left_by_session_end', 'continues_previous']);

        $runs = [];
        foreach ($pieces as $piece) {
            $instance = (int) $piece->instance_id;
            if (! isset($runs[$instance]) || ! $piece->continues_previous) {
                $runs[$instance][] = ['name' => $piece->name, 'at' => Carbon::parse($piece->at)->getTimestamp(), 'inside' => 0, 'bosses' => 0, 'deaths' => 0, 'open' => false, 'touched' => false];
            }
            $run = &$runs[$instance][array_key_last($runs[$instance])];
            $run['name'] ??= $piece->name;
            $run['inside'] += (int) $piece->inside_ms;
            $run['bosses'] += (int) $piece->bosses;
            $run['deaths'] += (int) $piece->deaths;
            $run['open'] = (bool) $piece->left_by_session_end;
            if ((int) $piece->session_start === $sessionStart) {
                $run['touched'] = true;
            }
            unset($run);
        }

        return $runs;
    }

    /**
     * @param  list<array{name: string|null, at: int, inside: int, bosses: int, deaths: int, open: bool, touched: bool}>  $runs
     * @return array{run: array{name: string|null, at: int, inside: int, bosses: int, deaths: int, open: bool, touched: bool}, beat: int}|null
     */
    private function best(array $runs): ?array
    {
        $best = null;
        foreach ($runs as $index => $run) {
            if (! $run['touched'] || $run['bosses'] < 1 || $run['inside'] < 1 || ($run['open'] && $index === array_key_last($runs))) {
                continue;
            }
            $earlier = array_slice($runs, 0, $index);
            if ($earlier === [] || $run['bosses'] < max(array_column($earlier, 'bosses'))) {
                continue;
            }
            $comparable = array_column(array_filter($earlier, fn (array $before): bool => $before['bosses'] === $run['bosses']), 'inside');
            if ($comparable === [] || $run['inside'] >= min($comparable)) {
                continue;
            }
            if ($best === null || $run['inside'] < $best['run']['inside']) {
                $best = ['run' => $run, 'beat' => min($comparable)];
            }
        }

        return $best;
    }
}
