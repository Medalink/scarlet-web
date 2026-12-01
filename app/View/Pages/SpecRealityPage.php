<?php

namespace App\View\Pages;

use App\Support\LevelBracket;
use App\Support\PageScope;
use App\Support\SpecFigure;
use App\View\Format;

/** The Spec Reality Check page from the answer of App\Actions\Public\SpecReality. */
final class SpecRealityPage
{
    public const string PATH = '/talents/specs';

    /**
     * @param  list<array{class: string, class_slug: string, name: string, slug: string, characters: int, figures: array<string, array{value: float, n: float}|null>}>  $specs
     * @return array{title: string, sub: string, brackets: list<array{label: string, href: string, on: bool}>, columns: list<array<string, mixed>>, rows: list<array<string, mixed>>}
     */
    public static function data(array $specs, LevelBracket $bracket, PageScope $scope): array
    {
        $figures = SpecFigure::cases();

        return [
            'title' => 'Spec reality check',
            'sub' => $specs === []
                ? 'No spec has enough characters yet.'
                : Format::count(count($specs), 'spec').' with at least '.Format::count((int) config('scarlet.min_characters'), 'character').($bracket === LevelBracket::All ? '.' : ', at '.mb_strtolower($bracket->label()).'.'),
            'brackets' => TalentSpecPage::control($bracket, self::PATH, $scope),
            'columns' => [
                ['label' => 'Spec'], ['label' => 'Class'], ['label' => 'Characters', 'numeric' => true],
                ...array_map(fn (SpecFigure $figure): array => ['label' => $figure->label(), 'numeric' => true], $figures),
            ],
            'rows' => array_map(fn (array $spec): array => ['cells' => [
                ['text' => $spec['name'].' →', 'href' => TalentSpecPage::link('/talents/'.$spec['class_slug'].'/'.$spec['slug'], $scope, $bracket), 'dot' => true, 'characterClass' => strtoupper($spec['class'])],
                Format::className($spec['class']),
                Format::number($spec['characters']),
                ...array_map(fn (SpecFigure $figure): array|string => self::cell($figure, $spec['figures'][$figure->value]), $figures),
            ]], $specs),
        ];
    }

    /**
     * @param  array{value: float, n: float}|null  $read
     * @return array<string, string>|string
     */
    private static function cell(SpecFigure $figure, ?array $read): array|string
    {
        return $read === null ? '' : ['text' => $figure->format($read['value']), 'note' => $figure->n($read['n'])];
    }
}
