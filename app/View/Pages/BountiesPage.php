<?php

namespace App\View\Pages;

use App\Actions\Public\ListBounties;
use App\Support\Bounty;
use App\Support\Cursor;

/** The data of the bounties page from the answer of App\Actions\Public\ListBounties. */
final class BountiesPage
{
    /**
     * @param  array{rows: list<array{id: int, name: string, need: string, level: string|null, zone: string|null}>, next: string|null}  $answer
     * @return array{views: list<array{label: string, href: string, on: bool}>, rule: string, empty: string, columns: list<array<string, mixed>>, rows: list<array<string, mixed>>, prev: string|null, next: string|null, step: int}
     */
    public static function data(Bounty $view, int $offset, array $answer): array
    {
        $previous = $offset - ListBounties::PAGE;

        return [
            'views' => array_map(fn (Bounty $each): array => ['label' => $each->label(), 'href' => self::url($each), 'on' => $each === $view], Bounty::cases()),
            'rule' => $view->rule(),
            'empty' => $view->empty(),
            'columns' => [['label' => $view->label()], ['label' => 'Missing'], ['label' => 'Facts']],
            'rows' => array_map(fn (array $row): array => ['cells' => [
                ['text' => $row['name'], 'href' => $view->href($row['id'])],
                $row['need'],
                implode(', ', array_filter([$row['level'], $row['zone']])),
            ]], $answer['rows']),
            'prev' => $offset > 0 ? self::url($view, $previous > 0 ? Cursor::encode($previous) : null) : null,
            'next' => $answer['next'] === null ? null : self::url($view, $answer['next']),
            'step' => ListBounties::PAGE,
        ];
    }

    private static function url(Bounty $view, ?string $cursor = null): string
    {
        $query = http_build_query(array_filter(['view' => $view === Bounty::Creatures ? null : $view->value, 'cursor' => $cursor]));

        return '/bounties'.($query === '' ? '' : '?'.$query);
    }
}
