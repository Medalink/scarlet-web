<?php

namespace App\Support\Recap;

use App\Models\MapRect;
use App\Support\FactTable;
use App\View\Sc\RecapView;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** The route of a session band: the path of its main character's pieces on the sheet of their main map, with the level-ups as marks, as the session page draws it but without building the recap. */
final class BandMap
{
    /**
     * One route read for each card and one query for the level-ups of all of them. A card with no route gets the whole sheet of its zone
     * (`cover`, no points, no marks) when the site's sheet manifest holds a sheet for the zone's map; that is one more query for the page.
     *
     * @param  array<int, array{character: int, starts: non-empty-list<int>, end: int, zone: string}>  $cards  by any key; `end` is the end of the card's last piece in seconds, `zone` the name its label shows
     * @return array<int, array<string, mixed>|null> the route spec by the card's key, null for a card with no path on a map and no sheet for its zone
     */
    public static function specs(array $cards): array
    {
        if ($cards === []) {
            return [];
        }
        $levels = self::levels($cards);
        $specs = [];
        foreach ($cards as $key => $card) {
            $scope = new Scope($card['character'], $card['starts']);
            $specs[$key] = RecapView::route([
                'route' => Route::read($scope),
                'levels' => array_map(fn (array $row): array => ['level' => $row['level'], 'at' => intdiv(max(0, $row['ms'] - $scope->start * 1000), 1000)], $levels[$key] ?? []),
                'moments' => [],
                'start' => $scope->start,
                'end' => $card['end'],
            ], true);
        }

        return self::sheets($cards, $specs);
    }

    /**
     * The specs with the whole sheet of its zone for each card that has no route. A name two drawn maps share takes the lower uiMap id.
     *
     * @param  array<int, array{zone: string}>  $cards
     * @param  array<int, array<string, mixed>|null>  $specs
     * @return array<int, array<string, mixed>|null>
     */
    private static function sheets(array $cards, array $specs): array
    {
        $bare = array_filter(array_keys(array_filter($specs, fn (?array $spec): bool => $spec === null)), fn (int $key): bool => $cards[$key]['zone'] !== '');
        $drawn = $bare === [] ? [] : self::sheetMaps();
        if ($drawn === []) {
            return $specs;
        }
        $maps = MapRect::query()->whereIn('name', array_unique(array_map(fn (int $key): string => $cards[$key]['zone'], $bare)))->whereIn('ui_map_id', $drawn)->orderByDesc('ui_map_id')->pluck('ui_map_id', 'name');
        foreach ($bare as $key) {
            $map = $maps->get($cards[$key]['zone']);
            if ($map !== null) {
                $specs[$key] = ['aspect' => Route::MAP_ASPECT, 'points' => [], 'breaks' => [], 'air' => [], 'marks' => [], 'cover' => true, 'art' => ['map' => (int) $map, 'frame' => [0, 0, 1, 1]]];
            }
        }

        return $specs;
    }

    /** @return list<int> the uiMap ids the committed sheet manifest draws, empty when the site has none */
    private static function sheetMaps(): array
    {
        $path = public_path('map-sheets/manifest.json');
        $manifest = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;

        return is_array($manifest) ? array_map(intval(...), array_column($manifest['places'] ?? [], 'id')) : [];
    }

    /**
     * @param  array<int, array{character: int, starts: non-empty-list<int>, end: int}>  $cards
     * @return array<int, list<array{level: int, ms: int}>> the level-ups of each card, oldest first
     */
    private static function levels(array $cards): array
    {
        $rows = DB::table(FactTable::LevelUps->value)->whereIn('character_id', array_unique(array_column($cards, 'character')))
            ->whereIn('session_start', array_merge(...array_column($cards, 'starts')))->where('ding', true)
            ->orderBy('at')->get(['character_id', 'session_start', 'at', 'reached']);

        $by = [];
        foreach ($cards as $key => $card) {
            foreach ($rows as $row) {
                if ((int) $row->character_id === $card['character'] && in_array((int) $row->session_start, $card['starts'], true)) {
                    $by[$key][] = ['level' => (int) $row->reached, 'ms' => (int) round(Carbon::parse((string) $row->at)->getPreciseTimestamp(3))];
                }
            }
        }

        return $by;
    }
}
