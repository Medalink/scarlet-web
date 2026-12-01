<?php

namespace App\View\Pages;

use App\Actions\Public\HardcoreLifeTable;
use App\Support\PlayerClass;
use App\View\Charts;
use App\View\Format;

/** The Danger Cliff of docs/DESIGN.md (Hardcore memorial) from the answer of App\Actions\Public\HardcoreLifeTable. */
final class DangerCliffPage
{
    public const int WORST = 5;

    public const string X_TITLE = 'Died at level';

    public const string Y_TITLE = 'Share of characters that reached the level';

    /**
     * @param  list<array{level: int, reached: int, died: int}>  $table
     * @return array{spec: array<string, mixed>, worst: list<array<string, mixed>>}|null null while no level has a bar
     */
    public static function data(array $table): ?array
    {
        $shown = array_values(array_filter($table, fn (array $row): bool => $row['reached'] > 0 && $row['reached'] >= (int) config('scarlet.min_characters')));
        if ($shown === []) {
            return null;
        }

        $hazard = fn (array $row): float => $row['died'] / $row['reached'] * 100;
        $ranked = $shown;
        usort($ranked, fn (array $a, array $b): int => [$hazard($b), $b['died'], $a['level']] <=> [$hazard($a), $a['died'], $b['level']]);
        $worst = array_slice(array_filter($ranked, fn (array $row): bool => $row['died'] > 0), 0, self::WORST);
        $marked = array_column($worst, 'level');
        $peak = max([1.0, ...array_map($hazard, $worst)]);

        $data = $say = [];
        foreach ($shown as $row) {
            $percent = round($hazard($row), 1);
            $data[] = [$row['level'], $percent, null, null, in_array($row['level'], $marked, true) ? $percent : null];
            $say[] = Format::line('Level '.$row['level'], ': '.Format::count($row['died'], 'character').' of '.Format::number($row['reached']).' that reached it died here, '.Format::number($percent, 1).'%'.(in_array($row['level'], $marked, true) ? ', one of the '.self::WORST.' worst levels' : ''));
        }
        $axis = Axis::nice((float) max(array_column($data, 1)), 3);

        return [
            'spec' => Charts::bars(['w' => 760, 'h' => 250, 'x0' => 0, 'x1' => HardcoreLifeTable::LAST + 1, 'y1' => $axis['max'], 'yt' => Charts::ticks($axis['ticks'], '%'), 'xt' => Charts::ticks(Axis::spread(1, HardcoreLifeTable::LAST, 6))], $data, 't', $say),
            'worst' => array_map(fn (array $row): array => [
                'label' => 'Level '.$row['level'],
                'value' => Format::number($hazard($row), 1).'% · '.Format::number($row['died']).' of '.Format::number($row['reached']),
                'share' => $hazard($row) / $peak * 100,
            ], $worst),
        ];
    }

    /** @return list<array{slug: string, label: string}> */
    public static function classes(): array
    {
        return array_map(fn (PlayerClass $class): array => ['slug' => $class->slug(), 'label' => Format::className($class->value)], PlayerClass::cases());
    }

    public static function empty(?PlayerClass $class): string
    {
        return $class === null ? 'No hardcore character has reached a level yet.' : 'No '.Format::className($class->value).' hardcore character has reached a level yet.';
    }
}
