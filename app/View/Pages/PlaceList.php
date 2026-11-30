<?php

namespace App\View\Pages;

use App\Support\EarningsSort;
use App\Support\PriceBasis;
use App\View\Format;
use Illuminate\Support\HtmlString;

/** One ranked place as the earnings page and the map list show it, and the numbered pin of the same place. */
final class PlaceList
{
    /**
     * The rows of a page of places at the chosen price basis. `marks` is the chip and the other figure of the sorted figure,
     * `move` the rank-move marker and `dots` the two dots of the sorted figure on one scale for the page, each as a share of
     * the page's highest, with `up` true when the current figure is the higher (prices rose). Sorted by time the figures do not follow
     * prices, so a row has the plain track and no dots.
     *
     * @param  list<array{rank: int, kind: string, map: int, name: string|null, cx: int, cy: int, nodes: int, seconds: float, worth: int, rate: float|null, other_worth: int, other_rate: float|null, other_rank: int|null, u: float|null, v: float|null}>  $places
     * @return list<array{rank: int, map: int, name: string, coords: string, rate: HtmlString|null, worth: HtmlString, hours: string, nodes: string, share: float, marks: HtmlString|null, move: HtmlString|null, dots: array{chosen: float, other: float, up: bool}|null}>
     */
    public static function rows(array $places, EarningsSort $sort, PriceBasis $basis): array
    {
        if ($places === []) {
            return [];
        }
        $top = max(1.0, ...array_map(fn (array $row): float => self::share($row, $sort), $places));
        $reach = max(1.0, ...array_map(fn (array $row): float => max(self::figure($row, $sort, false), self::figure($row, $sort, true)), $places));

        return array_map(fn (array $row): array => [
            'rank' => $row['rank'], 'map' => $row['map'], 'name' => $row['name'] ?? 'Map '.$row['map'], 'coords' => $row['cx'].', '.$row['cy'],
            'rate' => $row['rate'] === null ? null : Format::balance((int) round($row['rate'])), 'worth' => Format::balance($row['worth']),
            'hours' => Format::duration($row['seconds']), 'nodes' => Format::count($row['nodes'], 'node'),
            'share' => self::share($row, $sort) / $top * 100,
            'marks' => self::figureMarks($row, $sort, $basis), 'move' => PriceMarks::rankMove($row['rank'], $row['other_rank'], $basis),
            'dots' => self::dots($row, $sort, $basis, $reach),
        ], $places);
    }

    /** @param  array{worth: int, rate: float|null, other_worth: int, other_rate: float|null}  $row */
    private static function figure(array $row, EarningsSort $sort, bool $other): float
    {
        return (float) ($sort === EarningsSort::Worth ? $row[$other ? 'other_worth' : 'worth'] : ($row[$other ? 'other_rate' : 'rate'] ?? 0));
    }

    /**
     * @param  array{worth: int, rate: float|null, other_worth: int, other_rate: float|null}  $row
     * @return array{chosen: float, other: float, up: bool}|null
     */
    private static function dots(array $row, EarningsSort $sort, PriceBasis $basis, float $reach): ?array
    {
        if (! in_array($sort, [EarningsSort::Rate, EarningsSort::Worth], true)) {
            return null;
        }
        $chosen = self::figure($row, $sort, false);
        $other = self::figure($row, $sort, true);

        return ['chosen' => $chosen / $reach * 100, 'other' => $other / $reach * 100, 'up' => $basis === PriceBasis::Now ? $chosen >= $other : $other >= $chosen];
    }

    /**
     * The chip and the other figure of a place: its total when the places are sorted by total, else its rate.
     *
     * @param  array{worth: int, rate: float|null, other_worth: int, other_rate: float|null}  $row
     */
    private static function figureMarks(array $row, EarningsSort $sort, PriceBasis $basis): ?HtmlString
    {
        $total = $sort === EarningsSort::Worth;
        $chosen = $total ? $row['worth'] : $row['rate'];
        $other = $total ? $row['other_worth'] : $row['other_rate'];
        if ($chosen === null || $other === null) {
            return null;
        }
        $chip = PriceMarks::chip($chosen, $other, $basis);

        return $chip === null ? null : new HtmlString($chip.' <span>'.PriceMarks::was($other, $basis).($total ? '' : ' an hour').'</span>');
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
