<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

/**
 * How the talent pages credit what a character did to a build: an event counts for the build set by the character's
 * latest counted snapshot at or before it, until its next snapshot replaces it. The talent outcomes and Spec Reality
 * Check both read through here.
 */
final class TalentBuildSpans
{
    /** Every counted snapshot in the scope, with `until`, the time the character's next snapshot replaced it, null for the latest. */
    public static function snapshots(PageScope $scope): Builder
    {
        return DB::table('talent_snapshots as s')->where('s.counted', true)
            ->when($scope->ids !== null, fn ($query) => $query->whereIn('s.ruleset_id', (array) $scope->ids))
            ->selectRaw('s.character_id, s.at, s.level, s.build_hash, s.tab_points, s.spec_tab_id, lead(s.at) over (partition by s.character_id order by s.at) as until');
    }

    /** The counted rows of one fact table, `e`, that happened while a build of `$held` (`i`) was in force, at a level inside the range. */
    public static function events(Builder $held, string $table, int $from, int $to, string $levelColumn): Builder
    {
        return DB::query()->fromSub($held, 'i')
            ->join($table.' as e', function (JoinClause $join): void {
                $join->on('e.character_id', '=', 'i.character_id')->on('e.at', '>=', 'i.at')
                    ->where(fn ($until) => $until->whereNull('i.until')->orWhereColumn('e.at', '<', 'i.until'));
            })
            ->where('e.counted', true)->whereBetween($levelColumn, [$from, $to]);
    }

    /** The level-ups of `$held` for which the time spent in the level just left is complete (Scarlet saw both level-ups, with no unrecorded play between them), with that time as `cl.seconds`. */
    public static function timedLevelUps(Builder $held, int $from, int $to): Builder
    {
        return self::events($held, 'level_ups', $from, $to, 'e.reached')->where('e.ding', true)
            ->join('character_levels as cl', fn (JoinClause $join) => $join->on('cl.character_id', '=', 'e.character_id')->whereRaw('cl.level = e.reached - 1')->where('cl.completed', true)->where('cl.xp_off_spent', false));
    }
}
