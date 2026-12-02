<?php

namespace App\Actions\Runs;

use App\Actions\Public\DungeonKillPlaces;
use App\Actions\Public\ResolveNames;
use App\Support\DungeonFloorMask;
use App\Support\DungeonMaps;
use App\Support\DungeonPlacement;
use App\Support\NameKind;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Where a run killed, in order, on the floor pictures of its dungeon. */
class RunFloors
{
    public function __construct(private readonly ResolveNames $names) {}

    /**
     * One pin for each 10-yard cell the run killed in, numbered in the order the run first killed there; a kill in a cell already
     * pinned counts toward its pin. The floors are the dungeon page's pictures, each with the pins that lie on it by its `yards`.
     * On an instance drawn from plans a cell is also split by level and a pin lies on the plan its height chooses.
     * A floor with no `yards` or with no pin is left out, and so is every floor while the pictures are not on the disk.
     *
     * @param  array{at: CarbonImmutable, end_at: CarbonImmutable, character_id: int, instance_id: int, ruleset_id: int, name: string}  $run
     * @return list<array{label: string, src: string, width: int, height: int, credit: string|null, plan: bool, pins: list<array{n: int, left: float, top: float, label: string, kills: int}>}>
     */
    public function handle(array $run): array
    {
        $floors = DungeonMaps::floors($run['instance_id']);
        if ($floors === []) {
            return [];
        }
        $kills = DB::table('kill_places')
            ->where('character_id', $run['character_id'])->where('instance_id', $run['instance_id'])->where('ruleset_id', $run['ruleset_id'])->where('counted', true)
            ->whereBetween('at', [$run['at'], $run['end_at']])
            ->orderBy('at')->select('npc_id', 'x', 'y', 'z')->get();
        $cuts = DungeonMaps::cuts($run['instance_id']);
        $steps = [];
        foreach ($kills as $kill) {
            $level = $cuts === [] ? null : DungeonPlacement::level($cuts, $kill->z === null ? null : (int) $kill->z);
            $cell = floor($kill->x / DungeonKillPlaces::CELL).':'.floor($kill->y / DungeonKillPlaces::CELL).':'.($level ?? '');
            $steps[$cell] ??= ['x' => (int) $kill->x, 'y' => (int) $kill->y, 'z' => $kill->z === null ? null : (int) $kill->z, 'creature' => (int) $kill->npc_id, 'kills' => 0];
            $steps[$cell]['kills']++;
        }
        $names = $steps === [] ? [] : $this->names->handle(NameKind::Npc, array_values(array_unique(array_column($steps, 'creature'))));
        $placed = [];
        foreach (array_values($steps) as $at => $step) {
            foreach ($this->hits($floors, $cuts !== [], $step) as [$n, $left, $top]) {
                $placed[$n][] = ['n' => $at + 1, 'left' => round($left * 100, 2), 'top' => round($top * 100, 2), 'label' => $names[$step['creature']] ?? 'Creature '.$step['creature'], 'kills' => $step['kills']];
            }
        }
        $out = [];
        foreach ($floors as $n => $floor) {
            if (isset($placed[$n])) {
                $out[] = [
                    'label' => $floor['name'] ?? (count($floors) === 1 ? $run['name'] : 'Floor '.($n + 1)),
                    'src' => $floor['src'], 'width' => $floor['width'], 'height' => $floor['height'], 'credit' => $floor['credit'], 'plan' => $floor['plan'],
                    'pins' => $placed[$n],
                ];
            }
        }

        return $out;
    }

    /**
     * The floors a step lies on as index and share across and down: on a plan instance by the plan rule with the height
     * of the step's first kill (docs/DESIGN.md, Maps, Kill places on plans), else the first floor that holds it.
     *
     * @param  list<array{plan: bool, cut: float|null, yards: array{east: float, south: float, across: float}|null, mask: DungeonFloorMask|null}>  $floors
     * @param  array{x: int, y: int, z: int|null}  $step
     * @return list<array{0: int, 1: float, 2: float}>
     */
    private function hits(array $floors, bool $plans, array $step): array
    {
        if ($plans) {
            return DungeonPlacement::onPlans($step['x'] / 10, $step['y'] / 10, $step['z'] === null ? null : $step['z'] / 10, $floors);
        }
        foreach ($floors as $n => $floor) {
            $share = $floor['yards'] === null ? null : DungeonPlacement::onFloor($step['x'] / 10, $step['y'] / 10, $floor['yards']);
            if ($share !== null) {
                return [[$n, $share[0], $share[1]]];
            }
        }

        return [];
    }
}
