<?php

namespace App\Actions\Public;

use App\Support\DungeonMaps;
use App\Support\MergedRuns;
use App\Support\NameKind;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class DungeonKillPlaces
{
    /** Side of a cell, in the tenths of a yard the `KP` line stores: 10 yards. */
    public const int CELL = 100;

    public const int CACHE_SECONDS = 300;

    /** The most cells one instance answers with, the busiest first. */
    private const int LIMIT = 4000;

    public function __construct(private readonly ResolveNames $names) {}

    private static function cacheKey(int $instance, ?string $wing): string
    {
        return 'dungeon-places:'.$instance.($wing === null ? '' : ':'.md5($wing));
    }

    /**
     * Where creatures died in an instance, as cells of 10 yards of its map (`kill_places`, from `KP`): the creature, the
     * cell's column `cx` and row `cy` (x and y in tenths of a yard divided by {@see self::CELL}, rounded down) and the
     * kills in it, over every ruleset. A cell is kept for a creature only where `scarlet.min_characters` characters
     * killed it. The busiest cells come first, and the creatures with the kills they have in the cells kept. On an
     * instance drawn from plans a cell is also split by level, the number of the plan cuts at or below its height
     * ({@see DungeonMaps::cuts()}, null with no height), so levels over each other stay apart, and a fifth number holds
     * it; the other cells have four numbers (docs/DESIGN.md, Maps, Kill places on plans).
     *
     * With `$wing`, only the kills inside merged runs of that wing ({@see MergedRuns}). `progress` is one number for each
     * cell, in the same order: the middle of where in its run, in thousandths of the time from entry to last leave, its
     * kills fell, null for a kill with no run. `duration` is the median seconds from entry to last leave of those runs.
     *
     * @return array{cell: int, kills: int, creatures: list<array{id: int, name: string, kills: int}>, cells: list<array{0: int, 1: int, 2: int, 3: int, 4?: int|null}>, progress: list<int|null>, duration: int|null}
     */
    public function handle(int $instance, ?string $wing = null): array
    {
        return Cache::remember(self::cacheKey($instance, $wing), self::CACHE_SECONDS, fn (): array => $this->read($instance, $wing));
    }

    /** @return array{cell: int, kills: int, creatures: list<array{id: int, name: string, kills: int}>, cells: list<array{0: int, 1: int, 2: int, 3: int, 4?: int|null}>, progress: list<int|null>, duration: int|null} */
    private function read(int $instance, ?string $wing): array
    {
        $cuts = DungeonMaps::cuts($instance);
        $runs = MergedRuns::query(null, $instance, span: true, wing: $wing);
        $rows = DB::table('kill_places as kp')
            ->where('kp.counted', true)->where('kp.instance_id', $instance)
            ->when(
                $wing === null,
                fn (Builder $query): Builder => $query->leftJoinSub($runs, 'm', fn ($join) => $join->on('m.character_id', '=', 'kp.character_id')->whereColumn('kp.at', '>=', 'm.at')->whereColumn('kp.at', '<=', 'm.end_at')),
                fn (Builder $query): Builder => $query->joinSub($runs, 'm', fn ($join) => $join->on('m.character_id', '=', 'kp.character_id')->whereColumn('kp.at', '>=', 'm.at')->whereColumn('kp.at', '<=', 'm.end_at')),
            )
            ->selectRaw('kp.npc_id, floor(kp.x::numeric / ?)::int as cx, floor(kp.y::numeric / ?)::int as cy, count(distinct (kp.at, kp.character_id, kp.npc_id, kp.x, kp.y)) as n', [self::CELL, self::CELL])
            ->selectRaw('round((percentile_cont(0.5) within group (order by least(1.0, greatest(0.0, extract(epoch from kp.at - m.at) / extract(epoch from m.end_at - m.at))::float8)) filter (where m.end_at > m.at)) * 1000)::int as t')
            ->when($cuts !== [], fn (Builder $query): Builder => $query->selectRaw('width_bucket(kp.z, ?::int[]) as band', ['{'.implode(',', $cuts).'}'])->groupBy('band'))
            ->groupBy('kp.npc_id', 'cx', 'cy')
            ->havingRaw('count(distinct kp.character_id) >= ?', [(int) config('scarlet.min_characters')])
            ->orderByRaw('count(distinct (kp.at, kp.character_id, kp.npc_id, kp.x, kp.y)) desc')->orderBy('kp.npc_id')->orderBy('cx')->orderBy('cy')
            ->when($cuts !== [], fn (Builder $query): Builder => $query->orderBy('band'))
            ->limit(self::LIMIT)
            ->get();
        $cells = [];
        $progress = [];
        $kills = [];
        foreach ($rows as $row) {
            $cell = [(int) $row->npc_id, (int) $row->cx, (int) $row->cy, (int) $row->n];
            $cells[] = $cuts === [] ? $cell : [...$cell, $row->band === null ? null : (int) $row->band];
            $progress[] = $row->t === null ? null : max(0, min(1000, (int) $row->t));
            $kills[(int) $row->npc_id] = ($kills[(int) $row->npc_id] ?? 0) + (int) $row->n;
        }
        arsort($kills);
        $names = $kills === [] ? [] : $this->names->handle(NameKind::Npc, array_keys($kills));
        $creatures = [];
        foreach ($kills as $id => $n) {
            $creatures[] = ['id' => $id, 'name' => $names[$id] ?? 'Creature '.$id, 'kills' => $n];
        }

        return ['cell' => self::CELL, 'kills' => array_sum($kills), 'creatures' => $creatures, 'cells' => $cells, 'progress' => $progress, 'duration' => $this->duration($runs)];
    }

    private function duration(Builder $runs): ?int
    {
        $median = DB::query()->fromSub($runs, 'r')
            ->selectRaw('percentile_cont(0.5) within group (order by extract(epoch from end_at - at)::float8) as median')
            ->havingRaw('count(distinct character_id) >= ?', [(int) config('scarlet.min_characters')])
            ->value('median');

        return $median === null ? null : (int) round((float) $median);
    }
}
