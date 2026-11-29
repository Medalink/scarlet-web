<?php

namespace App\View\Pages\Admin;

use App\Actions\Admin\ListAddonErrors;
use App\Support\AddonErrorKind;
use App\View\Dates;
use App\View\Format;

/** The view data of /admin/errors from ListAddonErrors. */
final class ErrorsPage
{
    /**
     * @param  array<string, mixed>  $e
     * @return array<string, mixed>
     */
    public static function data(array $e): array
    {
        /** @var array{signatures: int, count: int, sessions: int, characters: int} $t */
        $t = $e['totals'];
        /** @var list<array{fix: array{version: string, commit: string}|null, kind: string, place: string, message: string, count: int, sessions: int, characters: int, versions: list<string>, first_at: string, last_at: string, stack: string}> $rows */
        $rows = $e['rows'];

        return [
            'nav' => AdminCharts::nav('/admin/errors'),
            'sub' => 'The errors Scarlet\'s own code hit on players\' PCs, the newest first.',
            'figures' => [
                ['label' => 'Errors', 'value' => Format::number($t['signatures'])],
                ['label' => 'Times raised', 'value' => Format::number($t['count'])],
                ['label' => 'Sessions', 'value' => Format::number($t['sessions'])],
                ['label' => 'Characters', 'value' => Format::number($t['characters'])],
            ],
            'heading' => $t['signatures'] > ListAddonErrors::SHOWN ? 'The '.ListAddonErrors::SHOWN.' newest of '.Format::number($t['signatures']) : 'Errors',
            'rows' => array_map(fn (array $row): array => self::row($row), $rows),
        ];
    }

    /**
     * @param  array{version: string, commit: string}|null  $fix
     * @param  list<string>  $versions
     * @return array{text: string, note?: string}
     */
    private static function fixed(?array $fix, array $versions): array
    {
        if ($fix === null) {
            return ['text' => ''];
        }

        $again = array_values(array_filter($versions, fn (string $v): bool => version_compare($v, $fix['version']) >= 0));

        return ['text' => $fix['version'], 'note' => $again === [] ? $fix['commit'] : 'Seen again in '.implode(', ', $again)];
    }

    /**
     * @param  array{fix: array{version: string, commit: string}|null, kind: string, place: string, message: string, count: int, sessions: int, characters: int, versions: list<string>, first_at: string, last_at: string, stack: string}  $row
     * @return array<string, mixed>
     */
    private static function row(array $row): array
    {
        $kind = AddonErrorKind::tryFrom($row['kind']);

        return [
            'cells' => [
                ['text' => $row['place'], 'code' => true, 'note' => $row['message']],
                $kind?->label() ?? $row['kind'],
                Format::number($row['count']),
                Format::number($row['sessions']),
                Format::number($row['characters']),
                $row['versions'] === [] ? ['text' => '', 'note' => 'Not reported'] : implode(', ', $row['versions']),
                self::fixed($row['fix'], $row['versions']),
                ['date' => Dates::moment($row['first_at'])],
                ['date' => Dates::moment($row['last_at'])],
            ],
            'detail' => [
                'summary' => 'Latest stack',
                'columns' => [['label' => 'Latest stack, innermost frame first', 'hide' => true]],
                'rows' => [['cells' => [['text' => str_replace('<', ' < ', $row['stack']) ?: 'No frames', 'code' => $row['stack'] !== '']]]],
            ],
        ];
    }
}
