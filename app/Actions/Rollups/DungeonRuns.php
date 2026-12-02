<?php

namespace App\Actions\Rollups;

use App\Support\MergedRuns;
use Illuminate\Support\Facades\DB;

class DungeonRuns
{
    /**
     * Runs per instance with the time inside as median and quartiles. A run that carries on the run before it
     * (the character left and came back, or logged out inside) is one run with the time and bosses of both, so
     * this reads the runs themselves: the continuous aggregate counts the pieces. An instance is shown when
     * `config('scarlet.min_characters')` characters ran it. The zone id and name are the ones most runs were recorded
     * under: a dungeon with its own uiMapID is stored under that id, not under its negative instance id.
     *
     * @param  int|list<int>|null  $rulesetId
     * @param  int|null  $instance  only this instance
     * @param  string|null  $wing  only the runs of this wing
     * @return list<array<string, mixed>> instance_id, zone_id, name, runs, characters, deaths, bosses, q1, median, q3
     */
    public function handle(int|array|null $rulesetId = null, ?int $instance = null, ?string $wing = null): array
    {
        $rows = DB::query()->fromSub(MergedRuns::query($rulesetId, $instance, wing: $wing), 'r')
            ->selectRaw('instance_id, coalesce(mode() within group (order by zone_id), -instance_id) as zone_id')
            ->selectRaw('coalesce(mode() within group (order by r.name), (select z.name from zones z where z.instance_id = r.instance_id order by z.id limit 1)) as name')
            ->selectRaw('count(*) as runs, count(distinct character_id) as characters, sum(deaths) as deaths, sum(bosses) as bosses')
            ->selectRaw('percentile_cont(0.25) within group (order by inside) as q1')
            ->selectRaw('percentile_cont(0.5) within group (order by inside) as median')
            ->selectRaw('percentile_cont(0.75) within group (order by inside) as q3')
            ->groupBy('instance_id')
            ->havingRaw('count(distinct character_id) >= ?', [(int) config('scarlet.min_characters')])
            ->orderByRaw('count(*) desc')
            ->orderBy('instance_id')
            ->get();

        return array_values($rows->map(fn (object $row): array => (array) $row)->all());
    }
}
