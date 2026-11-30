<?php

namespace App\View\Pages;

use App\Support\EarningsSort;
use App\View\Format;
use Illuminate\Support\HtmlString;

/** One ranked place as the earnings page and the map list show it, and the numbered pin of the same place. */
final class PlaceList
{
    /**
     * @param  list<array{rank: int, kind: string, map: int, name: string|null, cx: int, cy: int, nodes: int, seconds: float, worth: int, rate: float|null, u: float|null, v: float|null}>  $places
     * @return list<array{rank: int, map: int, name: string, coords: string, rate: HtmlString|null, worth: HtmlString, hours: string, nodes: string, share: float}>
     */
    public static function rows(array $places, EarningsSort $sort): array
    {
        if ($places === []) {
            return [];
        }
        $top = max(1.0, ...array_map(fn (array $row): float => self::share($row, $sort), $places));

        return array_map(fn (array $row): array => [
            'rank' => $row['rank'], 'map' => $row['map'], 'name' => $row['name'] ?? 'Map '.$row['map'], 'coords' => $row['cx'].', '.$row['cy'],
            'rate' => $row['rate'] === null ? null : Format::balance((int) round($row['rate'])), 'worth' => Format::balance($row['worth']),
            'hours' => Format::duration($row['seconds']), 'nodes' => Format::count($row['nodes'], 'node'),
            'share' => self::share($row, $sort) / $top * 100,
        ], $places);
    }

    /**
     * The numbered pins of the places that have a position; a pin's label is its rank.
     *
     * @param  list<array{rank: int, u: float|null, v: float|null}>  $places
     * @return list<array{kind: string, label: string, u: float, v: float}>
     */
    public static function marks(array $places): array
    {
        $marks = [];
        foreach ($places as $row) {
            if ($row['u'] !== null && $row['v'] !== null) {
                $marks[] = ['kind' => 'place', 'label' => (string) $row['rank'], 'u' => $row['u'], 'v' => $row['v']];
            }
        }

        return $marks;
    }

    /** @param  array{worth: int, seconds: float, rate: float|null}  $row */
    private static function share(array $row, EarningsSort $sort): float
    {
        return match ($sort) {
            EarningsSort::Worth => (float) $row['worth'],
            EarningsSort::Hours => (float) $row['seconds'],
            default => (float) ($row['rate'] ?? 0),
        };
    }
}
