<?php

namespace App\Actions\Public;

use App\Actions\Rollups\DungeonRuns;
use App\Support\DungeonJournalPins;
use App\Support\DungeonMaps;
use App\Support\NameKind;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class DungeonReplay
{
    public const int CACHE_SECONDS = 300;

    /** A wipe is drawn this far, in thousandths of the run, before the kill of its boss. */
    private const int WIPE_LEAD = 25;

    public function __construct(
        private readonly DungeonBosses $bosses,
        private readonly DungeonBossPins $pins,
        private readonly DungeonRuns $runs,
    ) {}

    private static function cacheKey(int $instance, ?string $wing): string
    {
        return 'dungeon-replay:'.$instance.($wing === null ? '' : ':'.md5($wing));
    }

    /**
     * The bosses and wipes of an instance (and wing) placed on its floors and in time, for the progression replay:
     * `floor`, `x` and `y` are the index of the floor of {@see DungeonPlaceLayers} and the share across and down in
     * thousandths of the boss's pin; `at_s` is the middle seconds from a run's entry to its kill and `t` that over
     * `$duration`, in thousandths; `rate` is the percent of runs that killed it. A boss with no pin is left out. A
     * wipe is placed at the pin of its boss, just before its kill.
     *
     * @param  array{cell: int, cells: list<array{0: int, 1: int, 2: int, 3: int, 4?: int|null}>}  $places
     * @return array{bosses: list<array{name: string, npc_id: int|null, floor: int, x: int, y: int, t: int|null, at_s: int|null, kills: int, wipes: int, rate: int|null, fight_s: int|null, href: string|null}>, wipes: list<array{name: string, floor: int, x: int, y: int, t: int|null, at_s: int|null, count: int}>}
     */
    public function handle(int $instance, ?string $wing, array $places, ?int $duration): array
    {
        return Cache::remember(self::cacheKey($instance, $wing), self::CACHE_SECONDS, fn (): array => $this->read($instance, $wing, $places, $duration));
    }

    /**
     * @param  array{cell: int, cells: list<array{0: int, 1: int, 2: int, 3: int, 4?: int|null}>}  $places
     * @return array{bosses: list<array{name: string, npc_id: int|null, floor: int, x: int, y: int, t: int|null, at_s: int|null, kills: int, wipes: int, rate: int|null, fight_s: int|null, href: string|null}>, wipes: list<array{name: string, floor: int, x: int, y: int, t: int|null, at_s: int|null, count: int}>}
     */
    private function read(int $instance, ?string $wing, array $places, ?int $duration): array
    {
        $floors = DungeonMaps::floors($instance);
        $catalog = DungeonMaps::instance($instance)['bosses'] ?? [];
        $bosses = $this->bosses->handle($instance, $catalog, null, $wing, withLoot: false);
        $names = array_values(array_unique([...$catalog, ...array_column($bosses, 'name'), ...array_column(array_merge([], ...array_column($floors, 'bosses')), 'name')]));
        $named = $names === [] ? [] : DB::table('names')->where('kind', NameKind::Npc->value)->whereIn('name', $names)->orderBy('votes')->orderByDesc('id')->get(['id', 'name']);
        $creatures = [];
        $known = [];
        foreach ($named as $row) {
            $creatures[$row->name][] = (int) $row->id;
            $known[mb_strtolower((string) $row->name)] = (int) $row->id;
        }
        $plans = array_any($floors, fn (array $floor): bool => $floor['plan']);
        $rawPins = ($plans ? $this->pins->handle($instance, array_intersect_key($creatures, array_flip($catalog)), $places) : []) + DungeonJournalPins::of($floors);
        $pins = [];
        foreach ($rawPins as $pinName => $pinPos) {
            $pins[mb_strtolower($pinName)] ??= $pinPos;
        }
        $runs = (int) ($this->runs->handle(null, $instance, $wing)[0]['runs'] ?? 0);
        $out = [];
        $lost = [];
        foreach ($bosses as $boss) {
            $key = mb_strtolower($boss['name']);
            $pin = $pins[$key] ?? null;
            if ($pin === null) {
                continue;
            }
            $x = (int) round($pin['x'] * 1000);
            $y = (int) round($pin['y'] * 1000);
            $t = $boss['median_at_s'] === null || ($duration ?? 0) <= 0 ? null : max(0, min(1000, (int) round($boss['median_at_s'] / $duration * 1000)));
            $npc = $known[$key] ?? null;
            $out[] = [
                'name' => $boss['name'], 'npc_id' => $npc, 'floor' => $pin['floor'], 'x' => $x, 'y' => $y, 't' => $t, 'at_s' => $boss['median_at_s'],
                'kills' => $boss['kills'], 'wipes' => $boss['wipes'],
                'rate' => $runs === 0 || $boss['kills'] === 0 ? null : (int) round(min(1, $boss['kills'] / $runs) * 100),
                'fight_s' => $boss['median_ms'] === null ? null : (int) round($boss['median_ms'] / 1000),
                'href' => $npc === null ? null : '/creatures/'.$npc,
            ];
            if ($boss['wipes'] > 0) {
                $lost[] = ['name' => $boss['name'], 'floor' => $pin['floor'], 'x' => $x, 'y' => $y, 't' => $t === null ? null : max(0, $t - self::WIPE_LEAD), 'at_s' => $boss['median_at_s'], 'count' => $boss['wipes']];
            }
        }

        return ['bosses' => $out, 'wipes' => $lost];
    }
}
