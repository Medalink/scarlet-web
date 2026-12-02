<?php

namespace App\Actions\Runs;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** The boss fights a run lost, one row per encounter with the wipes and the least health the boss was left with. */
class RunWipes
{
    /**
     * An encounter's wipes are those of the character's own uploads between the run's entry and its last leave. `best` is the lowest
     * boss health percent any wipe left, null when no wipe recorded one.
     *
     * @param  array{at: CarbonImmutable, end_at: CarbonImmutable, character_id: int, instance_id: int, ruleset_id: int}  $run
     * @return list<array{encounter_id: int, name: string|null, wipes: int, best: float|null}>
     */
    public function handle(array $run): array
    {
        $rows = DB::table('boss_wipes')
            ->where('character_id', $run['character_id'])->where('instance_id', $run['instance_id'])->where('ruleset_id', $run['ruleset_id'])->where('counted', true)
            ->whereBetween('at', [$run['at'], $run['end_at']])
            ->groupBy('encounter_id')
            ->orderByRaw('min(at)')
            ->selectRaw("encounter_id, min(name) filter (where name <> '') as name, count(*) as wipes, min(hp_pct) as best")
            ->get();

        return array_values($rows->map(fn (object $row): array => [
            'encounter_id' => (int) $row->encounter_id,
            'name' => $row->name === null ? null : (string) $row->name,
            'wipes' => (int) $row->wipes,
            'best' => $row->best === null ? null : (float) $row->best,
        ])->all());
    }
}
