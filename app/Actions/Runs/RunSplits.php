<?php

namespace App\Actions\Runs;

use App\Support\MergedRuns;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** The boss kills of a run, each as the seconds from entry, against the instance's median and fastest tenth for that encounter. */
class RunSplits
{
    /**
     * One row per boss of the run in the order killed. A kill belongs to the run when it falls between the run's entry and its last
     * leave. `median` and `top` (the tenth percentile, the faster end) are null for a boss with no encounter id, and for an encounter
     * killed in runs of under `scarlet.min_characters` characters.
     *
     * @param  array{at: CarbonImmutable, end_at: CarbonImmutable, character_id: int, instance_id: int, ruleset_id: int}  $run
     * @return list<array{encounter_id: int|null, name: string, seconds: float, fight: float|null, median: float|null, top: float|null}>
     */
    public function handle(array $run): array
    {
        $kills = DB::table('boss_kills')
            ->where('character_id', $run['character_id'])->where('instance_id', $run['instance_id'])->where('ruleset_id', $run['ruleset_id'])->where('counted', true)
            ->whereBetween('at', [$run['at'], $run['end_at']])
            ->groupBy('encounter_id')
            ->groupByRaw('case when encounter_id is null then name end')
            ->orderByRaw('min(at)')
            ->selectRaw("encounter_id, min(name) filter (where name <> '') as name, min(at) as at, (array_agg(duration_ms order by at))[1] as duration_ms")
            ->get();
        $ids = array_values(array_unique(array_map(fn (mixed $id): int => (int) $id, array_filter($kills->pluck('encounter_id')->all()))));
        $server = $ids === [] ? [] : $this->server($run, $ids);

        return array_values($kills->map(fn (object $kill): array => [
            'encounter_id' => $kill->encounter_id === null ? null : (int) $kill->encounter_id,
            'name' => (string) ($kill->name ?? ($kill->encounter_id === null ? 'Boss' : 'Encounter '.$kill->encounter_id)),
            'seconds' => (float) CarbonImmutable::parse((string) $kill->at, 'UTC')->diffInSeconds($run['at'], true),
            'fight' => $kill->duration_ms === null ? null : (int) $kill->duration_ms / 1000,
            'median' => $server[(int) $kill->encounter_id]['median'] ?? null,
            'top' => $server[(int) $kill->encounter_id]['top'] ?? null,
        ])->all());
    }

    /**
     * The median and the fastest tenth of each encounter's seconds from entry, over the other runs of the instance and ruleset, an encounter
     * shown only where `scarlet.min_characters` characters killed it. Percentiles have no query-builder form, so `selectRaw` carries them.
     *
     * @param  array{at: CarbonImmutable, end_at: CarbonImmutable, character_id: int, instance_id: int, ruleset_id: int}  $run
     * @param  list<int>  $ids
     * @return array<int, array{median: float, top: float}>
     */
    private function server(array $run, array $ids): array
    {
        $offsets = DB::query()->fromSub(MergedRuns::query($run['ruleset_id'], $run['instance_id'], span: true), 'm')
            ->join('boss_kills as b', function ($join): void {
                $join->on('b.character_id', '=', 'm.character_id')->whereColumn('b.at', '>=', 'm.at')->whereColumn('b.at', '<=', 'm.end_at');
            })
            ->where('b.counted', true)->where('b.instance_id', $run['instance_id'])->where('b.ruleset_id', $run['ruleset_id'])
            ->whereIn('b.encounter_id', $ids)
            ->whereRaw('not (m.character_id = ? and m.at = ?)', [$run['character_id'], $run['at']])
            ->groupBy('m.character_id', 'm.at', 'b.encounter_id')
            ->selectRaw('m.character_id, b.encounter_id, extract(epoch from min(b.at) - m.at) as seconds');
        $rows = DB::query()->fromSub($offsets, 'o')
            ->groupBy('encounter_id')
            ->havingRaw('count(distinct character_id) >= ?', [(int) config('scarlet.min_characters')])
            ->selectRaw('encounter_id, percentile_cont(0.5) within group (order by seconds) as median, percentile_cont(0.1) within group (order by seconds) as top')
            ->get();
        $server = [];
        foreach ($rows as $row) {
            $server[(int) $row->encounter_id] = ['median' => (float) $row->median, 'top' => (float) $row->top];
        }

        return $server;
    }
}
