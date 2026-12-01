<?php

namespace App\View\Pages;

use App\Support\LegacyFigure;
use App\Support\LegacyTree;
use App\View\Format;

/** The Legacy Tree ROI page from the answer of App\Actions\Public\LegacyTreeRoi. */
final class LegacyTreePage
{
    public const string PATH = '/talents/legacy';

    /**
     * @param  array{characters: int, figures: list<LegacyFigure>, trees: list<array{tree: LegacyTree, nodes: list<array{node: int, name: string, holders: int, pick: float, figures: array<string, array{before: float, after: float, characters: int}|null>}>}>}  $answer
     * @return array{title: string, sub: string, columns: list<array<string, mixed>>, trees: list<array{id: string, label: string, rows: list<array<string, mixed>>}>}
     */
    public static function data(array $answer): array
    {
        $figures = $answer['figures'];
        $nodes = array_sum(array_map(fn (array $tree): int => count($tree['nodes']), $answer['trees']));

        return [
            'title' => 'Legacy tree ROI',
            'sub' => $nodes === 0
                ? 'No Legacy node has enough characters yet.'
                : Format::count($nodes, 'node').' held by at least '.Format::count((int) config('scarlet.min_characters'), 'character').' of '.Format::number($answer['characters']).'. Before and after compare the same characters around their purchase and do not show cause.',
            'columns' => [
                ['label' => 'Node'], ['label' => 'Characters', 'numeric' => true], ['label' => 'Pick rate', 'numeric' => true],
                ...array_map(fn (LegacyFigure $figure): array => ['label' => $figure->label(), 'numeric' => true], $figures),
            ],
            'trees' => array_map(fn (array $tree): array => [
                'id' => 'h-'.strtolower($tree['tree']->label()),
                'label' => $tree['tree']->label(),
                'rows' => array_map(fn (array $node): array => ['cells' => [
                    $node['name'],
                    Format::number($node['holders']),
                    Format::percent($node['pick'], 1),
                    ...array_map(fn (LegacyFigure $figure): array|string => self::cell($figure, $node['figures'][$figure->value] ?? null), $figures),
                ]], $tree['nodes']),
            ], $answer['trees']),
        ];
    }

    /**
     * @param  array{before: float, after: float, characters: int}|null  $read
     * @return array<string, string>|string
     */
    private static function cell(LegacyFigure $figure, ?array $read): array|string
    {
        if ($read === null) {
            return '';
        }
        $change = $figure->change($read['before'], $read['after']);

        return [
            'text' => $change ?? $figure->format($read['after']),
            'note' => $figure->format($read['before']).' → '.$figure->format($read['after']).', '.Format::count($read['characters'], 'character'),
        ];
    }
}
