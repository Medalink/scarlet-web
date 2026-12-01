<?php

namespace App\View\Pages;

use App\Actions\Market\FarmingSources;
use App\Support\Cursor;
use App\Support\FarmingFaction;
use App\Support\FarmingFilter;
use App\Support\FarmingKind;
use App\Support\FarmingLevel;
use App\Support\FarmingSort;
use App\Support\Server;
use App\View\Dates;
use App\View\Format;
use Illuminate\Support\HtmlString;

/** The data of the farming board (docs/comps/market-farming.html) from the answer of App\Actions\Market\FarmingBoard. */
final class FarmingPage
{
    public const string PATH = '/market/farming';

    /**
     * @param  array{rows: list<array<string, mixed>>, more: bool, ranked: int, totals: array{windows: int, seconds: float, characters: int, first_at: string|null, last_at: string|null}, scanned_at: string|null}  $board
     * @param  list<array{id: int, slug: string, label: string, kind: string|null}>  $rulesets
     * @return array<string, mixed>
     */
    public static function from(FarmingFilter $filter, array $board, array $rulesets, int $offset, int $limit): array
    {
        $totals = $board['totals'];
        $rows = $board['rows'];
        $shown = count($rows);
        $params = $filter->params();

        return [
            'sub' => self::sub($totals),
            'figures' => $totals['windows'] === 0 ? [] : [
                ['label' => 'Sources ranked', 'value' => Format::number($board['ranked'])],
                ['label' => 'Windows', 'value' => Format::number($totals['windows'])],
                ['label' => 'Hours', 'value' => Format::number($totals['seconds'] / 3600)],
                ['label' => 'Characters', 'value' => Format::number($totals['characters'])],
            ],
            'kinds' => self::kinds($filter),
            'form' => self::form($filter, $rulesets, $limit),
            'columns' => [
                ['label' => '#', 'class' => 'rk'], ['label' => 'Source'], ['label' => 'Kind'], ['label' => 'Zone'], ['label' => 'Looter level', 'numeric' => true],
                ['label' => 'Gold an hour', 'numeric' => true], ['label' => 'Windows', 'numeric' => true], ['label' => 'Hours', 'numeric' => true],
                ['label' => 'Characters', 'numeric' => true], ['label' => 'Top item'],
            ],
            'rows' => array_map(fn (array $row, int $i): array => self::row($row, $offset + $i + 1), $rows, array_keys($rows)),
            'prev' => $offset > 0 ? self::url([...$params, 'cursor' => $offset - $limit > 0 ? Cursor::encode($offset - $limit) : null, 'limit' => $limit === Cursor::DEFAULT_LIMIT ? null : (string) $limit]) : null,
            'next' => $board['more'] ? self::url([...$params, 'cursor' => Cursor::encode($offset + $limit), 'limit' => $limit === Cursor::DEFAULT_LIMIT ? null : (string) $limit]) : null,
            'step' => $limit,
            'range' => $shown === 0 ? '' : ($offset + 1).' to '.($offset + $shown).' of '.Format::number($board['ranked']),
            'empty' => $totals['windows'] === 0 ? 'No solo loot is recorded for these filters yet.' : 'No source has the windows, time, sessions and characters to be ranked under these filters yet.',
            'credit' => MarketCredit::line($board['scanned_at']),
            'minimums' => 'A source is listed from '.FarmingSources::MIN_WINDOWS.' windows, '.intdiv(FarmingSources::MIN_SECONDS, 60).' minutes, '.FarmingSources::MIN_SESSIONS.' sessions and '.max(1, (int) config('scarlet.min_characters')).' '.(max(1, (int) config('scarlet.min_characters')) === 1 ? 'character' : 'characters').'.',
            'reach' => FarmingSources::DAYS,
            'window' => FarmingSources::WINDOW_SECONDS,
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private static function row(array $row, int $rank): array
    {
        $kind = FarmingKind::from((string) $row['kind']);
        $zone = $row['zone'];
        $low = $row['level_min'];
        $high = $row['level_max'];
        $level = $low === null || $high === null ? '' : ($low === $high ? (string) $low : $low.' to '.$high);

        return ['cells' => [
            ['text' => (string) $rank, 'class' => 'rk'],
            ['text' => $row['name'], 'href' => $row['path']],
            $kind->label(),
            is_array($zone) ? ['text' => $zone['name'], 'href' => $zone['path']] : '',
            $kind === FarmingKind::Fishing ? '' : $level,
            ['text' => Format::money((int) $row['copper']), 'note' => $row['capped'] ? 'capped' : null],
            Format::number((int) $row['windows']),
            Format::number((float) $row['hours'], 1),
            Format::number((int) $row['characters']),
            $row['top'] === null ? '' : ['text' => (string) $row['top_name'], 'href' => '/items/'.$row['top']],
        ]];
    }

    /**
     * `6,840 solo windows by 41 characters, Nov 2 to Dec 1.`
     *
     * @param  array{windows: int, seconds: float, characters: int, first_at: string|null, last_at: string|null}  $totals
     */
    private static function sub(array $totals): string|HtmlString
    {
        $lead = 'Sources ranked by the gold an hour players made from them';
        if ($totals['windows'] === 0 || $totals['first_at'] === null || $totals['last_at'] === null) {
            return $lead.'. No solo loot is recorded yet.';
        }

        return Dates::join($lead.', '.Format::count($totals['windows'], 'solo window').' by '.Format::count($totals['characters'], 'character').', ', Dates::range($totals['first_at'], $totals['last_at']), '.');
    }

    /** @return list<array{label: string, href: string, on: bool}> */
    private static function kinds(FarmingFilter $filter): array
    {
        $carry = array_diff_key($filter->params(), ['kind' => 1]);

        return [
            ['label' => 'All sources', 'href' => self::url($carry), 'on' => $filter->kind === null],
            ...array_map(fn (FarmingKind $kind): array => ['label' => $kind->plural(), 'href' => self::url([...$carry, 'kind' => $kind->value]), 'on' => $filter->kind === $kind], FarmingKind::cases()),
        ];
    }

    /**
     * @param  list<array{id: int, slug: string, label: string, kind: string|null}>  $rulesets
     * @return array<string, mixed>
     */
    private static function form(FarmingFilter $filter, array $rulesets, int $limit): array
    {
        $chosen = $filter->scope->ruleset?->slug();

        return [
            'kind' => $filter->kind?->value,
            'limit' => $limit === Cursor::DEFAULT_LIMIT ? null : $limit,
            'ruleset' => $chosen,
            'rulesets' => array_values(array_map(fn (array $ruleset): array => ['value' => $ruleset['slug'], 'label' => $ruleset['label']], array_filter($rulesets, fn (array $ruleset): bool => $ruleset['kind'] !== null || $ruleset['slug'] === $chosen))),
            'server' => $filter->scope->server->value,
            'servers' => array_map(fn (Server $server): array => ['value' => $server->value, 'label' => $server->label()], Server::cases()),
            'level' => $filter->level?->value,
            'levels' => array_map(fn (FarmingLevel $level): array => ['value' => $level->value, 'label' => $level->label()], FarmingLevel::cases()),
            'faction' => $filter->faction?->value,
            'factions' => array_map(fn (FarmingFaction $faction): array => ['value' => $faction->value, 'label' => $faction->label()], FarmingFaction::cases()),
            'sort' => $filter->sort->value,
            'sorts' => array_map(fn (FarmingSort $sort): array => ['value' => $sort->value, 'label' => $sort->label()], FarmingSort::cases()),
        ];
    }

    /** @param  array<string, string|null>  $params */
    private static function url(array $params): string
    {
        $params = array_filter($params, fn (mixed $value): bool => $value !== null);

        return self::PATH.($params === [] ? '' : '?'.http_build_query($params));
    }
}
