<?php

namespace App\View\Pages;

use App\Support\Board;
use App\Support\PageScope;
use App\Support\Server;
use App\Support\Spotlight;
use App\View\Dates;
use App\View\Format;
use Carbon\CarbonImmutable;
use Illuminate\Support\HtmlString;

/** The data of the hall at /leaderboards from the answer of App\Actions\Public\LeaderboardHall. */
final class LeaderboardHallPage
{
    public const string PATH = '/leaderboards';

    /**
     * @param  array{scope: PageScope, boards: list<array{board: Board, lead: array<string, mixed>|null, total: int}>, week: array{from: CarbonImmutable, to: CarbonImmutable, spotlights: list<array{spotlight: Spotlight, rows: list<array{name: string, class: string, value: int|float, note: string|null}>}>}}  $r
     * @param  list<array{id: int, slug: string, label: string, kind: string|null}>  $rulesets
     * @return array<string, mixed>
     */
    public static function data(array $r, array $rulesets): array
    {
        $scope = $r['scope'];
        $filters = Filters::onPage($scope, $rulesets, self::PATH);
        $query = self::query($scope);

        $entries = array_map(fn (array $item): array => self::entry($item['board'], $item['lead'], $item['total'], $query), $r['boards']);
        $groups = [];
        $quiet = [];
        foreach ($r['boards'] as $i => $item) {
            if ($entries[$i]['name'] === null) {
                $quiet[$item['board']->group()][] = $entries[$i];

                continue;
            }
            $groups[$item['board']->group()][] = $entries[$i];
        }

        return [
            'title' => 'Leaderboards',
            'groups' => $groups,
            'quiet' => $quiet,
            'sub' => count($r['boards']).' boards of public characters. Each names who leads it now.',
            'filters' => $filters,
            'week' => self::week($r['week']),
            'boards' => array_map(fn (array $item): array => self::entry($item['board'], $item['lead'], $item['total'], $query), $r['boards']),
        ];
    }

    /**
     * The block above the boards: the dates of the week and each spotlight that has a row. Null when none has.
     *
     * @param  array{from: CarbonImmutable, to: CarbonImmutable, spotlights: list<array{spotlight: Spotlight, rows: list<array{name: string, class: string, value: int|float, note: string|null}>}>}  $week
     * @return array{range: HtmlString, spotlights: list<array{label: string, rule: string, columns: list<array<string, mixed>>, rows: list<array<string, mixed>>}>}|null
     */
    private static function week(array $week): ?array
    {
        if ($week['spotlights'] === []) {
            return null;
        }

        return [
            'range' => Dates::range($week['from'], $week['to']),
            'spotlights' => array_map(function (array $item): array {
                $spotlight = $item['spotlight'];
                $noted = array_filter(array_column($item['rows'], 'note')) !== [];

                return [
                    'label' => $spotlight->label(),
                    'rule' => $spotlight->rule(),
                    'columns' => [['label' => 'Character'], ['label' => 'Result', 'numeric' => true], ...($noted ? [['label' => 'Dungeon']] : [])],
                    'rows' => array_map(fn (array $row): array => ['cells' => [
                        ['text' => Format::characterName($row['name']), 'href' => '/c/'.rawurlencode($row['name']), 'dot' => true, 'characterClass' => $row['class']],
                        trim($spotlight->format($row['value']).' '.$spotlight->unit()),
                        ...($noted ? [$row['note'] ?? ''] : []),
                    ]], $item['rows']),
                ];
            }, $week['spotlights']),
        ];
    }

    /**
     * The path of the hall, with the ruleset or server of the scope.
     *
     * @return array<string, string|null>
     */
    public static function query(PageScope $scope): array
    {
        return ['ruleset' => $scope->ruleset?->slug(), 'server' => $scope->server === Server::All ? null : $scope->server->value];
    }

    /**
     * @param  array<string, string|null>  $query
     */
    public static function link(array $query = []): string
    {
        $query = array_filter($query, fn (?string $value): bool => $value !== null && $value !== '');

        return self::PATH.($query === [] ? '' : '?'.http_build_query($query));
    }

    /**
     * @param  array<string, mixed>|null  $lead
     * @param  array<string, string|null>  $query
     * @return array{icon: string, title: string, href: string, name: string|null, page: string|null, class: string|null, value: string|null, count: string}
     */
    private static function entry(Board $board, ?array $lead, int $total, array $query): array
    {
        return [
            'icon' => $board->icon(),
            'title' => LeaderboardPage::name($board),
            'href' => LeaderboardPage::link($board, $query),
            'name' => $lead === null ? null : Format::characterName((string) $lead['name']),
            'page' => $lead === null ? null : '/c/'.rawurlencode((string) $lead['name']),
            'class' => $lead === null ? null : (string) $lead['class'],
            'value' => $lead === null ? null : $board->format($lead['value']),
            'count' => ($board === Board::MostDistance ? 'world widths, ' : '').Format::count($total, 'character'),
        ];
    }
}
