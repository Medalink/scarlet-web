<?php

namespace App\Actions\Discord;

use App\Events\DungeonBestSet;
use App\Support\MergedRuns;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class FindDungeonBests
{
    /**
     * The personal bests a decoded session set. A run is the pieces `MergedRuns` joins: a piece that continues the one
     * before it belongs to the same run, and the database joins them, one row for each run of the character at the
     * session's instances. A run is a best when it is finished (its last piece did not end with the
     * session, or a later run followed), killed at least one boss and as many as the character's most there, and took
     * less time than every earlier run that killed as many. A first run at an instance, and a run that killed more bosses
     * than any before it, has nothing to beat. The fastest best of each instance is returned.
     *
     * @return list<DungeonBestSet>
     */
    public function handle(int $characterId, int $sessionStart): array
    {
        $instances = array_values(DB::table('dungeon_runs')->where('character_id', $characterId)->where('session_start', $sessionStart)
            ->where('counted', true)->distinct()->pluck('instance_id')->map(fn (mixed $id): int => (int) $id)->all());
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
     * @param  list<int>  $instances
     * @return array<int, list<array{name: string|null, at: int, inside: int, bosses: int, deaths: int, open: bool, touched: bool}>> the character's runs at each instance, oldest first, `inside` in milliseconds
     */
    private function runs(int $characterId, array $instances, int $sessionStart): array
    {
        $rows = MergedRuns::query(instance: $instances, character: $characterId, session: $sessionStart)->orderBy('at')->get();

        $runs = [];
        foreach ($rows as $row) {
            $runs[(int) $row->instance_id][] = [
                'name' => $row->name,
                'at' => Carbon::parse($row->at)->getTimestamp(),
                'inside' => (int) round((float) $row->inside * 1000),
                'bosses' => (int) $row->bosses,
                'deaths' => (int) $row->deaths,
                'open' => (bool) $row->open,
                'touched' => (bool) $row->touched,
            ];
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
