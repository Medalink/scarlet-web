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
     * and the zone id and name most of its pieces were recorded under. Counted rows only. With `$session`, each row also
     * says whether any of its pieces belongs to that session (`touched`) and whether its last piece ended with its
     * session (`open`).
     *
     * With `$since`, only the runs that started at or after it: pieces from a day before are read so a run that carries on from before is still joined whole.
     *
     * With `$character`, only the runs of that character. With `$span`, each row also carries `level` (the character's level at
     * its first piece), `end_at` (the last leave, or the last entry plus its time inside), `run_token` (the last the pieces carry,
     * or null), `wing` (the first the pieces name, or null) and `wipes` (the pieces' summed): what a run page compares by.
     *
     * With `$wing`, only the runs whose wing (the first the pieces name) is that one, and each row carries `wing`.
     *
     * @param  int|list<int>|null  $rulesetId
     * @param  int|list<int>|null  $instance
     */
    public static function query(int|array|null $rulesetId = null, int|array|null $instance = null, ?CarbonInterface $since = null, ?int $character = null, ?int $session = null, bool $span = false, ?string $wing = null): Builder
    {
        $pieces = DB::table('dungeon_runs')
            ->where('counted', true)
            ->when($since !== null, fn (Builder $query): Builder => $query->where('at', '>=', $since?->copy()->subDay()))
            ->when(is_int($rulesetId), fn (Builder $query): Builder => $query->where('ruleset_id', $rulesetId))
            ->when(is_array($rulesetId), fn (Builder $query): Builder => $query->whereIn('ruleset_id', $rulesetId))
            ->when(is_int($instance), fn (Builder $query): Builder => $query->where('instance_id', $instance))
            ->when(is_array($instance), fn (Builder $query): Builder => $query->whereIn('instance_id', $instance))
            ->when($character !== null, fn (Builder $query): Builder => $query->where('character_id', $character))
            ->selectRaw('instance_id, zone_id, name, character_id, at, inside_ms, bosses, deaths, run_index')
            ->when($session !== null, fn (Builder $query): Builder => $query->selectRaw('session_start, left_by_session_end'))
            ->when($span, fn (Builder $query): Builder => $query->selectRaw("level, run_token, wing, wipes, coalesce(left_at, at + inside_ms * interval '1 millisecond') as end_at"))
            ->when($wing !== null && ! $span, fn (Builder $query): Builder => $query->selectRaw('wing'))
            ->selectRaw('sum((not continues_previous)::int) over (partition by character_id, instance_id order by at, run_index) as run');

        return DB::query()->fromSub($pieces, 'p')
            ->groupBy('instance_id', 'character_id', 'run')
            ->when($since !== null, fn (Builder $query): Builder => $query->havingRaw('min(at) >= ?', [$since]))
            ->selectRaw('instance_id, character_id, min(at) as at, sum(inside_ms) / 1000.0 as inside, sum(bosses) as bosses, sum(deaths) as deaths')
            ->selectRaw('mode() within group (order by zone_id) as zone_id, mode() within group (order by name) as name')
            ->when($session !== null, fn (Builder $query): Builder => $query
                ->selectRaw('bool_or(session_start = ?) as touched', [$session])
                ->selectRaw('(array_agg(left_by_session_end order by at desc, run_index desc))[1] as open'))
            ->when($wing !== null && ! $span, fn (Builder $query): Builder => $query->selectRaw('(array_agg(wing order by at, run_index) filter (where wing is not null))[1] as wing'))
            ->when($wing !== null, fn (Builder $query): Builder => $query->havingRaw('(array_agg(wing order by at, run_index) filter (where wing is not null))[1] = ?', [$wing]))
            ->when($span, fn (Builder $query): Builder => $query->selectRaw('(array_agg(level order by at, run_index))[1] as level, max(end_at) as end_at, (array_agg(run_token order by at desc, run_index desc) filter (where run_token is not null))[1] as run_token, (array_agg(wing order by at, run_index) filter (where wing is not null))[1] as wing, sum(wipes) as wipes'));
    }
}
