<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/**
 * The dungeon floor maps on the `maps` disk under `dungeons/` (tools/map-tiles/dungeons.mjs): `dungeons.json` and
 * `<instance map id>/<floor>.webp`. The list is read once in `CACHE_SECONDS`, so a page view makes no storage call.
 */
final class DungeonMaps
{
    public const string FOLDER = 'dungeons';

    private const int CACHE_SECONDS = 300;

    private const string CACHE_KEY = 'dungeon-maps:state';

    /**
     * Every dungeon and raid the build lists, by map id, with the facts of Places.lua. An instance with no picture is
     * listed too. Empty while the maps are not on the disk.
     *
     * @return array<int, array{name: string|null, raid: bool, levels: array{0: int, 1: int}|null, wings: list<string>, bosses: list<string>}>
     */
    public static function catalog(): array
    {
        $catalog = [];
        foreach (self::state()['maps'] as $id => $map) {
            $catalog[(int) $id] = self::facts($map);
        }

        return $catalog;
    }

    /** @return array{name: string|null, raid: bool, levels: array{0: int, 1: int}|null, wings: list<string>, bosses: list<string>}|null */
    public static function instance(int $instance): ?array
    {
        $map = self::state()['maps'][(string) $instance] ?? null;

        return $map === null ? null : self::facts($map);
    }

    /**
     * The floors of an instance, first floor first, or none while the maps are not on the disk or have none for it.
     * `src` carries the version of the build, so one address always holds the same bytes. A boss's x and y are shares
     * of the picture, across and down. `yards` is where the picture lies on the instance's map, when it is known: the
     * yards east and south of the top-left corner and across the picture (docs/DESIGN.md "Dungeon maps"). A floor drawn
     * from the app's plans has `plan` true, the `cut` and `low` heights of the plan in yards and the size of its own
     * picture; the other floors have the size the list gives for all of them. A plan's `mask` says where it has floor,
     * null when it has floor everywhere in its frame.
     *
     * @return list<array{name: string|null, credit: string|null, plan: bool, cut: float|null, low: float|null, yards: array{east: float, south: float, across: float}|null, mask: DungeonFloorMask|null, src: string, width: int, height: int, bosses: list<array{name: string, x: float, y: float}>}>
     */
    public static function floors(int $instance): array
    {
        $state = self::state();
        $floors = [];
        foreach ($state['maps'][(string) $instance]['floors'] ?? [] as $n => $floor) {
            $floors[] = [
                'name' => isset($floor['name']) ? (string) $floor['name'] : null,
                'credit' => isset($floor['credit']) ? (string) $floor['credit'] : null,
                'plan' => (bool) ($floor['plan'] ?? false),
                'cut' => isset($floor['cut']) ? (float) $floor['cut'] : null,
                'low' => isset($floor['low']) ? (float) $floor['low'] : null,
                'yards' => isset($floor['yards']) ? ['east' => (float) $floor['yards'][0], 'south' => (float) $floor['yards'][1], 'across' => (float) $floor['yards'][2]] : null,
                'mask' => DungeonFloorMask::fromFloor($floor['mask'] ?? null),
                'src' => '/dungeon-maps/'.$instance.'/'.($n + 1).'.webp?v='.$state['version'],
                'width' => (int) ($floor['width'] ?? $state['width']),
                'height' => (int) ($floor['height'] ?? $state['height']),
                'bosses' => array_values(array_map(
                    fn (array $boss): array => ['name' => (string) $boss['name'], 'x' => (float) $boss['x'], 'y' => (float) $boss['y']],
                    $floor['bosses'] ?? [],
                )),
            ];
        }

        return $floors;
    }

    /**
     * The cut heights of an instance's plans in tenths of a yard, ascending and without repeats: the heights a kill
     * place's level is counted by (docs/DESIGN.md "Kill places on plans"). Empty when the instance is not drawn from plans.
     *
     * @return list<int>
     */
    public static function cuts(int $instance): array
    {
        $cuts = [];
        foreach (self::floors($instance) as $floor) {
            if ($floor['plan'] && $floor['cut'] !== null) {
                $cuts[(int) round($floor['cut'] * 10)] = true;
            }
        }
        ksort($cuts);

        return array_keys($cuts);
    }

    /**
     * @param  array<string, mixed>  $map
     * @return array{name: string|null, raid: bool, levels: array{0: int, 1: int}|null, wings: list<string>, bosses: list<string>}
     */
    private static function facts(array $map): array
    {
        return [
            'name' => isset($map['name']) ? (string) $map['name'] : null,
            'raid' => (bool) ($map['raid'] ?? false),
            'levels' => isset($map['levels'][0], $map['levels'][1]) ? [(int) $map['levels'][0], (int) $map['levels'][1]] : null,
            'wings' => array_values(array_map(strval(...), $map['wings'] ?? [])),
            'bosses' => array_values(array_map(strval(...), $map['bosses'] ?? [])),
        ];
    }

    public static function path(string $inside): string
    {
        return self::FOLDER.'/'.$inside;
    }

    /** @return array<string, mixed> the list `dungeons.json` holds, with no maps while it is not on the disk */
    private static function state(): array
    {
        return Cache::memo()->remember(self::CACHE_KEY, self::CACHE_SECONDS, function (): array {
            $disk = Storage::disk('maps');
            $list = $disk->exists(self::path('dungeons.json')) ? json_decode((string) $disk->get(self::path('dungeons.json')), true) : null;

            return is_array($list) && isset($list['version'], $list['width'], $list['height'], $list['maps']) ? $list : ['maps' => []];
        });
    }
}
