<?php

namespace App\Support\Recap;

use App\Support\FactTable;
use App\View\Sc\RecapView;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** The route of a session band: the path of its main character's pieces on the sheet of their main map, with the level-ups as marks, as the session page draws it but without building the recap. */
final class BandMap
{
    /**
     * One route read for each card and one query for the level-ups of all of them.
     *
     * @param  array<int, array{character: int, starts: non-empty-list<int>, end: int}>  $cards  by any key; `end` is the end of the card's last piece in seconds
     * @return array<int, array<string, mixed>|null> the route spec by the card's key, null for a card whose pieces have no path on a map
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

        return $specs;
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
