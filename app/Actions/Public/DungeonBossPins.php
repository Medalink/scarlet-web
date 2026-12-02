<?php

namespace App\Actions\Public;

use App\Support\DungeonMaps;
use App\Support\DungeonPlacement;

/** Pins the bosses of an instance drawn from plans where they were killed most (docs/DESIGN.md, Maps, Bosses on plans). */
class DungeonBossPins
{
    /**
     * For each boss, the kept kill-place cell of a creature of its name with the most kills that lies on a plan, as the
     * plan's index and the share of the picture across and down. A boss with no such cell has no entry.
     *
     * @param  int  $instance  the instance map id
     * @param  array<string, list<int>>  $creatures  the creature ids of each boss name
     * @param  array{cell: int, cells: list<array{0: int, 1: int, 2: int, 3: int, 4?: int|null}>}  $places  {@see DungeonKillPlaces}
     * @return array<string, array{floor: int, x: float, y: float}>
     */
    public function handle(int $instance, array $creatures, array $places): array
    {
        $floors = DungeonMaps::floors($instance);
        $cuts = DungeonMaps::cuts($instance);
        $half = $places['cell'] / 2;
        $pins = [];
        foreach ($creatures as $name => $ids) {
            foreach ($places['cells'] as $cell) {
                if (! in_array($cell[0], $ids, true)) {
                    continue;
                }
                $at = DungeonPlacement::onPlans(($cell[1] * $places['cell'] + $half) / 10, ($cell[2] * $places['cell'] + $half) / 10, DungeonPlacement::levelHeight($cuts, $cell[4] ?? null), $floors)[0] ?? null;
                if ($at !== null) {
                    $pins[$name] = ['floor' => $at[0], 'x' => $at[1], 'y' => $at[2]];
                    break;
                }
            }
        }

        return $pins;
    }
}
