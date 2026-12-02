<?php

namespace App\Actions\Public;

use App\Support\DungeonFloorMask;
use App\Support\DungeonMaps;
use App\Support\DungeonPlacement;

class DungeonPlaceLayers
{
    public function __construct(private readonly DungeonKillPlaces $places) {}

    /**
     * Where creatures died in an instance, placed for drawing (docs/DESIGN.md, Maps, Kill places). Each cell of
     * {@see DungeonKillPlaces} is placed by its middle: on every floor with `yards` whose picture it lies on, as the
     * share across and down in thousandths, and, when it lies on none, in the plot of yards east and south of the map's
     * corner. On an instance drawn from plans a cell lies on the plan its level and position choose, or on every plan
     * that holds it when it has no level (Kill places on plans). A floor without `yards` takes no kill place: `floors`
     * holds null for it.
     *
     * @return array{cell: int, kills: int, creatures: list<array{id: int, name: string, kills: int}>, floors: list<list<array{0: int, 1: int, 2: int, 3: int}>|null>, plot: list<array{0: int, 1: int, 2: int, 3: int}>}
     */
    public function handle(int $instance): array
    {
        $places = $this->places->handle($instance);
        $floors = DungeonMaps::floors($instance);
        $cuts = DungeonMaps::cuts($instance);
        $placed = [];
        $plot = [];
        $half = $places['cell'] / 2;
        foreach ($places['cells'] as $cell) {
            [$npc, $cx, $cy, $n] = $cell;
            $x = ($cx * $places['cell'] + $half) / 10;
            $y = ($cy * $places['cell'] + $half) / 10;
            $found = false;
            foreach ($this->hits($floors, $cuts, $x, $y, $cell[4] ?? null) as [$i, $px, $py]) {
                $placed[$i][] = [$npc, (int) round($px * 1000), (int) round($py * 1000), $n];
                $found = true;
            }
            if (! $found) {
                [$east, $south] = DungeonPlacement::sheet($x, $y);
                $plot[] = [$npc, (int) round($east), (int) round($south), $n];
            }
        }

        return ['cell' => $places['cell'], 'kills' => $places['kills'], 'creatures' => $places['creatures'], 'floors' => array_map(fn (array $floor, int $i): ?array => $floor['yards'] === null ? null : ($placed[$i] ?? []), $floors, array_keys($floors)), 'plot' => $plot];
    }

    /**
     * @param  list<array{plan: bool, cut: float|null, yards: array{east: float, south: float, across: float}|null, mask: DungeonFloorMask|null}>  $floors
     * @param  list<int>  $cuts
     * @return list<array{0: int, 1: float, 2: float}>
     */
    private function hits(array $floors, array $cuts, float $x, float $y, ?int $level): array
    {
        if ($cuts !== []) {
            return DungeonPlacement::onPlans($x, $y, DungeonPlacement::levelHeight($cuts, $level), $floors);
        }
        $hits = [];
        foreach ($floors as $i => $floor) {
            $at = $floor['yards'] === null ? null : DungeonPlacement::onFloor($x, $y, $floor['yards']);
            if ($at !== null) {
                $hits[] = [$i, $at[0], $at[1]];
            }
        }

        return $hits;
    }
}
