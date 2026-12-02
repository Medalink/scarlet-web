<?php

namespace App\Actions\Public;

use App\Support\MergedRuns;
use Illuminate\Support\Facades\DB;

class DungeonRunSeries
{
    /** Bins of the clear-time spread, the last holding every longer run. */
    public const int BINS = 24;

    /** Days of the runs over time, ending yesterday. */
    public const int DAYS = 56;

    /** Seconds in a clear-time bin of a dungeon: 5 minutes. */
    public const int DUNGEON_STEP = 300;

    /** Seconds in a clear-time bin of a raid: 15 minutes. */
    public const int RAID_STEP = 900;

    /**
     * How long runs of one instance took and when they were run, from the merged runs: `times` is the runs in each
     * clear-time bin (`bin` 0 holds the runs under one step, the last bin the runs that took longer than the chart) and
     * `days` the runs started each of the last {@see self::DAYS} days, by UTC date. The caller applies the
     * minimum-characters rule: this answers for an instance it already shows. With `$wing`, only the runs of that wing.
     *
     * @param  int|list<int>|null  $rulesetId
     * @return array{step: int, times: array<int, int>, days: array<string, int>}
     */
    public function handle(int|array|null $rulesetId, int $instance, bool $raid, ?string $wing = null): array
    {
        $step = $raid ? self::RAID_STEP : self::DUNGEON_STEP;
        $times = DB::query()->fromSub(MergedRuns::query($rulesetId, $instance, wing: $wing), 'r')
            ->selectRaw('least(floor(inside / ?), ?)::int as bin, count(*) as runs', [$step, self::BINS])
            ->groupBy('bin')->orderBy('bin')
            ->pluck('runs', 'bin')->map(fn (mixed $runs): int => (int) $runs)->all();
        $since = now('UTC')->startOfDay()->subDays(self::DAYS);
        $days = DB::query()->fromSub(MergedRuns::query($rulesetId, $instance, wing: $wing), 'r')
            ->selectRaw("(at at time zone 'UTC')::date as day, count(*) as runs")
            ->where('at', '>=', $since)
            ->groupBy('day')->orderBy('day')
            ->pluck('runs', 'day')->map(fn (mixed $runs): int => (int) $runs)->all();

        return ['step' => $step, 'times' => $times, 'days' => $days];
    }
}
