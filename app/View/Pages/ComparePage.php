<?php

namespace App\View\Pages;

use App\Support\Compare\Better;
use App\Support\Compare\Comparison;
use App\Support\Compare\Figure;
use App\View\Charts;
use App\View\Format;

/** The sections of /compare: one for each figure with rows on both sides, drawn as two lines on one axis (rows by level) or as a table (the rest). */
final class ComparePage
{
    private const int TOP = 60;

    private const array LINES = ['a', 'b thin'];

    /**
     * @return list<array{id: string, heading: string, chart: array<string, mixed>|null, label: string, line: array{0: string, 1: string}|null, columns: list<array<string, mixed>>, rows: list<array<string, mixed>>, summary: string|null}>
     */
    public static function sections(Comparison $comparison): array
    {
        $sections = [];
        foreach (Figure::cases() as $figure) {
            $pair = $comparison->rows[$figure->value] ?? null;
            if ($pair === null) {
                continue;
            }
            $names = [$comparison->sides[0]->label, $comparison->sides[1]->label];
            $chart = is_int($pair[0][0]['at']) ? self::chart($figure, $pair, $names) : null;
            $table = $chart === null ? self::table($figure, $pair, $names) : null;
            $sections[] = [
                'id' => $figure->value,
                'heading' => $figure->label(),
                'chart' => $chart['spec'] ?? null,
                'label' => $figure->label().': '.$names[0].' and '.$names[1],
                'line' => $chart['line'] ?? null,
                'columns' => $table['columns'] ?? [],
                'rows' => $table['rows'] ?? [],
                'summary' => $table['summary'] ?? null,
            ];
        }

        return $sections;
    }

    /**
     * @param  array{0: list<array{at: int|string, value: float, second?: float}>, 1: list<array{at: int|string, value: float, second?: float}>}  $pair
     * @param  list<string>  $names
     * @return array{spec: array<string, mixed>, line: array{0: string, 1: string}}
     */
    private static function chart(Figure $figure, array $pair, array $names): array
    {
        $scale = $figure === Figure::Gold ? 10000 : 3600;
        $suffix = $figure === Figure::Gold ? 'g' : 'h';
        $points = array_map(fn (array $rows): array => array_map(fn (array $row): array => [(int) $row['at'], $row['value'] / $scale], $rows), $pair);
        $lead = count($pair[1]) > count($pair[0]) ? 1 : 0;
        $other = 1 - $lead;
        $byLevel = array_column($pair[$other], 'value', 'at');
        $say = [];
        foreach ($pair[$lead] as $row) {
            $level = (int) $row['at'];
            $mine = isset($byLevel[$level]) ? $figure->reading($names[$other], (string) $level, $figure->format((float) $byLevel[$level])) : null;
            $say[] = Format::line('Level '.$level, ': '.implode('; ', array_filter([$figure->reading($names[$lead], (string) $level, $figure->format($row['value'])), $mine])).'.');
        }
        $top = max([2, ...array_column($points[0], 0), ...array_column($points[1], 0)]);
        $axis = Axis::nice((float) max([0.0, ...array_column($points[0], 1), ...array_column($points[1], 1)]));
        $series = array_map(fn (int $side): array => ['cls' => self::LINES[$side], 'pts' => $points[$side]], [0, 1]);
        $last = count($say) - 1;

        return [
            'spec' => Charts::line(['x0' => 1, 'x1' => min($top, self::TOP), 'y1' => $axis['max'], 'yt' => Charts::ticks($axis['ticks'], $suffix), 'xt' => Charts::ticks(Axis::spread(1, min($top, self::TOP))), 'lead' => $lead], $series, $say, $last, $figure->value.'-out'),
            'line' => $say[$last],
        ];
    }

    /**
     * @param  array{0: list<array{at: int|string, value: float, second?: float}>, 1: list<array{at: int|string, value: float, second?: float}>}  $pair
     * @param  list<string>  $names
     * @return array{columns: list<array<string, mixed>>, rows: list<array<string, mixed>>, summary: string|null}
     */
    private static function table(Figure $figure, array $pair, array $names): array
    {
        $second = isset($pair[0][0]['second']);
        $columns = [['label' => $figure->rowName()], ['label' => $names[0], 'numeric' => true], ['label' => $names[1], 'numeric' => true]];
        if ($second) {
            $columns = [['label' => $figure->rowName()], ['label' => $names[0].', best', 'numeric' => true], ['label' => $names[1].', best', 'numeric' => true], ['label' => $names[0].', median', 'numeric' => true], ['label' => $names[1].', median', 'numeric' => true]];
        }
        $by = array_column($pair[1], null, 'at');
        $rows = [];
        $leads = [0, 0, 0];
        foreach ($pair[0] as $mine) {
            $theirs = $by[$mine['at']] ?? ['value' => 0.0, 'second' => 0.0];
            $lead = $figure->better()->lead($mine['value'], $theirs['value']);
            $leads[$lead ?? 2]++;
            $cells = [(string) $mine['at'], self::cell($figure, $mine['value'], $lead === 0), self::cell($figure, $theirs['value'], $lead === 1)];
            if ($second) {
                $median = $figure->better()->lead($mine['second'] ?? 0.0, $theirs['second'] ?? 0.0);
                $cells[] = self::cell($figure, $mine['second'] ?? 0.0, $median === 0);
                $cells[] = self::cell($figure, $theirs['second'] ?? 0.0, $median === 1);
            }
            $rows[] = ['cells' => $cells];
        }
        $summary = $figure->better() === Better::Neither ? null : $names[0].' is ahead in '.$leads[0].', '.$names[1].' in '.$leads[1].' and '.$leads[2].' are level.';

        return ['columns' => $columns, 'rows' => $rows, 'summary' => $summary];
    }

    /** @return array{text: string, note?: string} */
    private static function cell(Figure $figure, float $value, bool $ahead): array
    {
        return ['text' => $figure->format($value), ...($ahead ? ['note' => 'ahead'] : [])];
    }
}
