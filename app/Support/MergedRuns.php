<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The dungeon runs of `dungeon_runs` with the pieces of one run joined: a run that carries on the run before it (the
 * character left and came back, or logged out inside) is one run with the time and bosses of both.
 */
final class MergedRuns
{
    /**
     * One row per run: instance_id, character_id, at (the start of its first piece), inside (seconds), bosses, deaths,
     * and the zone id and name most of its pieces were recorded under. Counted rows only.
     *
     * With `$since`, only the runs that started at or after it: pieces from a day before are read so a run that carries on from before is still joined whole.
     *
     * @param  int|list<int>|null  $rulesetId
     */
    public static function query(int|array|null $rulesetId = null, ?int $instance = null, ?CarbonInterface $since = null): Builder
    {
        $pieces = DB::table('dungeon_runs')
            ->where('counted', true)
            ->when($since !== null, fn (Builder $query): Builder => $query->where('at', '>=', $since?->copy()->subDay()))
            ->when(is_int($rulesetId), fn (Builder $query): Builder => $query->where('ruleset_id', $rulesetId))
            ->when(is_array($rulesetId), fn (Builder $query): Builder => $query->whereIn('ruleset_id', $rulesetId))
            ->when($instance !== null, fn (Builder $query): Builder => $query->where('instance_id', $instance))
            ->selectRaw('instance_id, zone_id, name, character_id, at, inside_ms, bosses, deaths')
            ->selectRaw('sum((not continues_previous)::int) over (partition by character_id, instance_id order by at, run_index) as run');

        return DB::query()->fromSub($pieces, 'p')
            ->groupBy('instance_id', 'character_id', 'run')
            ->when($since !== null, fn (Builder $query): Builder => $query->havingRaw('min(at) >= ?', [$since]))
            ->selectRaw('instance_id, character_id, min(at) as at, sum(inside_ms) / 1000.0 as inside, sum(bosses) as bosses, sum(deaths) as deaths')
            ->selectRaw('mode() within group (order by zone_id) as zone_id, mode() within group (order by name) as name');
    }
}
