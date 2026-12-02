<?php

namespace App\Actions\Public;

use App\Support\DungeonFloorMask;
use App\Support\DungeonMaps;
use App\Support\DungeonPlacement;
use App\Support\MergedRuns;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class DungeonPlaceLayers
{
    public function __construct(private readonly DungeonKillPlaces $places, private readonly DungeonReplay $replay) {}

    /**
     * Where creatures died in an instance, placed for drawing (docs/DESIGN.md, Maps, Kill places). Each cell of
     * {@see DungeonKillPlaces} is placed by its middle: on every floor with `yards` whose picture it lies on, as the
     * share across and down in thousandths, and, when it lies on none, in the plot of yards east and south of the map's
     * corner. On an instance drawn from plans a cell lies on the plan its level and position choose, or on every plan
     * that holds it when it has no level (Kill places on plans). A floor without `yards` takes no kill place: `floors`
     * holds null for it. A placed cell is `[creature, across, down, kills, t]`, `t` the thousandths of a run at which its
     * kills fell (null with no run). `replay` places the bosses and wipes in space and time ({@see DungeonReplay}).
     *
     * @return array{cell: int, kills: int, creatures: list<array{id: int, name: string, kills: int}>, floors: list<list<array{0: int, 1: int, 2: int, 3: int, 4: int|null}>|null>, plot: list<array{0: int, 1: int, 2: int, 3: int, 4: int|null}>, replay: array{wing: string|null, duration: int|null, bosses: list<array<string, mixed>>, wipes: list<array<string, mixed>>}}
     */
    public function handle(int $instance, ?string $wing = null): array
    {
        $wing = $this->knownWing($instance, $wing);
        $places = $this->places->handle($instance, $wing);
        $floors = DungeonMaps::floors($instance);
        $cuts = DungeonMaps::cuts($instance);
        $placed = [];
        $plot = [];
        $half = $places['cell'] / 2;
        foreach ($places['cells'] as $i => $cell) {
            [$npc, $cx, $cy, $n] = $cell;
            $t = $places['progress'][$i] ?? null;
            $x = ($cx * $places['cell'] + $half) / 10;
            $y = ($cy * $places['cell'] + $half) / 10;
            $found = false;
            foreach ($this->hits($floors, $cuts, $x, $y, $cell[4] ?? null) as [$floor, $px, $py]) {
                $placed[$floor][] = [$npc, (int) round($px * 1000), (int) round($py * 1000), $n, $t];
                $found = true;
            }
            if (! $found) {
                [$east, $south] = DungeonPlacement::sheet($x, $y);
                $plot[] = [$npc, (int) round($east), (int) round($south), $n, $t];
            }
        }

        $duration = $places['duration'] ?? null;
        $every = $wing === null ? $places : $this->places->handle($instance);
        $replay = $this->replay->handle($instance, $wing, $every, $duration);

        return [
            'cell' => $places['cell'], 'kills' => $places['kills'], 'creatures' => $places['creatures'],
            'floors' => array_map(fn (array $floor, int $i): ?array => $floor['yards'] === null ? null : ($placed[$i] ?? []), $floors, array_keys($floors)),
            'plot' => $plot,
            'replay' => ['wing' => $wing, 'duration' => $duration, ...$replay],
        ];
    }

    private static function wingsCacheKey(int $instance): string
    {
        return 'dungeon-wings:'.$instance;
    }

    private function knownWing(int $instance, ?string $wing): ?string
    {
        if ($wing === null) {
            return null;
        }
        $known = Cache::remember(self::wingsCacheKey($instance), DungeonKillPlaces::CACHE_SECONDS, fn (): array => DB::query()
            ->fromSub(MergedRuns::query(null, $instance, span: true), 'r')
            ->whereNotNull('wing')->where('wing', '<>', '')->where('bosses', '>', 0)
            ->groupBy('wing')
            ->havingRaw('count(distinct character_id) >= ?', [(int) config('scarlet.min_characters')])
            ->pluck('wing')->map(fn (mixed $name): string => (string) $name)->all());

        return in_array($wing, $known, true) ? $wing : null;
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
