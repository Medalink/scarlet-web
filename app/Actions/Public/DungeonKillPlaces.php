<?php

namespace App\Actions\Public;

use App\Support\DungeonMaps;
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

    private static function cacheKey(int $instance): string
    {
        return 'dungeon-places:'.$instance;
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
     * @return array{cell: int, kills: int, creatures: list<array{id: int, name: string, kills: int}>, cells: list<array{0: int, 1: int, 2: int, 3: int, 4?: int|null}>}
     */
    public function handle(int $instance): array
    {
        return Cache::remember(self::cacheKey($instance), self::CACHE_SECONDS, fn (): array => $this->read($instance));
    }

    /** @return array{cell: int, kills: int, creatures: list<array{id: int, name: string, kills: int}>, cells: list<array{0: int, 1: int, 2: int, 3: int, 4?: int|null}>} */
    private function read(int $instance): array
    {
        $cuts = DungeonMaps::cuts($instance);
        $rows = DB::table('kill_places')
            ->where('counted', true)->where('instance_id', $instance)
            ->selectRaw('npc_id, floor(x::numeric / ?)::int as cx, floor(y::numeric / ?)::int as cy, count(*) as n', [self::CELL, self::CELL])
            ->when($cuts !== [], fn (Builder $query): Builder => $query->selectRaw('width_bucket(z, ?::int[]) as band', ['{'.implode(',', $cuts).'}'])->groupBy('band'))
            ->groupBy('npc_id', 'cx', 'cy')
            ->havingRaw('count(distinct character_id) >= ?', [(int) config('scarlet.min_characters')])
            ->orderByRaw('count(*) desc')->orderBy('npc_id')->orderBy('cx')->orderBy('cy')
            ->when($cuts !== [], fn (Builder $query): Builder => $query->orderBy('band'))
            ->limit(self::LIMIT)
            ->get();
        $cells = [];
        $kills = [];
        foreach ($rows as $row) {
            $cell = [(int) $row->npc_id, (int) $row->cx, (int) $row->cy, (int) $row->n];
            $cells[] = $cuts === [] ? $cell : [...$cell, $row->band === null ? null : (int) $row->band];
            $kills[(int) $row->npc_id] = ($kills[(int) $row->npc_id] ?? 0) + (int) $row->n;
        }
        arsort($kills);
        $names = $kills === [] ? [] : $this->names->handle(NameKind::Npc, array_keys($kills));
        $creatures = [];
        foreach ($kills as $id => $n) {
            $creatures[] = ['id' => $id, 'name' => $names[$id] ?? 'Creature '.$id, 'kills' => $n];
        }

        return ['cell' => self::CELL, 'kills' => array_sum($kills), 'creatures' => $creatures, 'cells' => $cells];
    }
}
