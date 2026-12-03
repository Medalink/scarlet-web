<?php

namespace App\View\Character;

use App\Support\Battlenet\AchievementKind;
use App\Support\History\HistoryEvent;
use App\Support\History\HistoryScope;
use App\Support\History\HistorySource;
use App\Support\History\LifetimeStat;
use App\Support\History\StatisticGroup;
use App\View\Dates;
use App\View\Format;
use Illuminate\Support\HtmlString;

/**
 * The Lifetime, Statistics and History of /c/{name}, and the progression of /players/{name}, from the answer of
 * App\Actions\Public\ReadCharacterHistory.
 *
 * @phpstan-import-type Event from HistoryEvent
 */
final class History
{
    public const int SHOWN = 50;

    private const int MILESTONES = 5;

    private const array LABELS = [LifetimeStat::Kills->value => 'Kills', LifetimeStat::Quests->value => 'Quests', LifetimeStat::Deaths->value => 'Deaths'];

    /**
     * @param  array<string, mixed>  $h  the answer of ReadCharacterHistory
     * @param  bool  $economy  whether visitors see the character's gold; the Gold and items statistics follow it
     * @return array{lifetime: list<array{label: string, total: string, split: string|null}>, statistics: list<array{group: string, rows: list<array{name: string, value: string}>}>, months: list<array{month: string, items: list<array{at: HtmlString, label: string, note: string|null}>}>, older: list<array{month: string, items: list<array{at: HtmlString, label: string, note: string|null}>}>, count: int, hasOlder: int}
     */
    public static function character(array $h, bool $economy): array
    {
        /** @var list<Event> $newest */
        $newest = array_reverse($h['events']);

        return [
            'lifetime' => self::lifetime($h['lifetime']),
            'statistics' => self::statistics($h['statistics'], $economy),
            'months' => self::months(array_slice($newest, 0, self::SHOWN)),
            'older' => self::months(array_slice($newest, self::SHOWN)),
            'count' => count($newest),
            'hasOlder' => max(0, count($newest) - self::SHOWN),
        ];
    }

    /**
     * @param  array<string, mixed>  $h  the answer of ReadCharacterHistory
     * @return array{rows: list<array{cells: list<string|array<string, mixed>>}>, level: list<int|float>, kills: list<int|float>, milestones: list<array{at: HtmlString, label: string, note: string|null}>}|null
     */
    public static function progression(array $h): ?array
    {
        $milestones = array_values(array_filter(array_reverse($h['events']), fn (array $event): bool => $event['scope'] === HistoryScope::Character && ($event['kind'] === AchievementKind::Level || $event['source'] === HistorySource::Blizzard)));
        if ($h['progress'] === [] && $milestones === []) {
            return null;
        }
        $points = $h['progress'];
        $rows = array_values(array_map(fn (array $p): array => ['cells' => [
            ['date' => Dates::day($p['at'])], $p['level'] === null ? '–' : (string) $p['level'],
            $p['kills'] === null ? '–' : Format::number($p['kills']), $p['quests'] === null ? '–' : Format::number($p['quests']), $p['deaths'] === null ? '–' : Format::number($p['deaths']),
        ]], array_slice(array_reverse($points), 0, 12)));

        return [
            'rows' => $rows,
            'level' => array_values(array_filter(array_column($points, 'level'), fn (?int $v): bool => $v !== null)),
            'kills' => array_values(array_filter(array_column($points, 'kills'), fn (?int $v): bool => $v !== null)),
            'milestones' => array_map(self::item(...), array_slice($milestones, 0, self::MILESTONES)),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array{label: string, total: string, split: string|null}>
     */
    private static function lifetime(array $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            if ($row['blizzard'] === null) {
                continue;
            }
            $parts = [];
            if (($row['scarlet_total'] ?? 0) > 0 && $row['total'] > 0) {
                $parts[] = Format::number($row['scarlet_total']).' recorded by Scarlet';
            }
            if (($row['before_scarlet'] ?? 0) > 0) {
                $parts[] = Format::number($row['before_scarlet']).' before Scarlet';
            }
            if (($row['uncounted'] ?? 0) > 0) {
                $parts[] = Format::number($row['uncounted']).' not recorded by Scarlet';
            }
            $out[] = ['label' => self::LABELS[$row['key']], 'total' => Format::number($row['total']), 'split' => $parts === [] ? null : implode(' · ', $parts)];
        }

        return $out;
    }

    /**
     * @param  list<array{id: int, name: string, value: int|float}>  $stats
     * @return list<array{group: string, rows: list<array{name: string, value: string}>}>
     */
    private static function statistics(array $stats, bool $economy): array
    {
        $by = [];
        foreach ($stats as $stat) {
            $group = StatisticGroup::of($stat['name']);
            if ($group === StatisticGroup::Wealth && ! $economy) {
                continue;
            }
            $by[$group->value][] = ['name' => $stat['name'], 'value' => Format::number($stat['value'])];
        }
        $out = [];
        foreach (StatisticGroup::cases() as $group) {
            if (isset($by[$group->value])) {
                $rows = $by[$group->value];
                usort($rows, fn (array $a, array $b): int => strcmp($a['name'], $b['name']));
                $out[] = ['group' => $group->value, 'rows' => $rows];
            }
        }

        return $out;
    }

    /**
     * @param  list<Event>  $events  newest first
     * @return list<array{month: string, items: list<array{at: HtmlString, label: string, note: string|null}>}>
     */
    private static function months(array $events): array
    {
        $by = [];
        foreach ($events as $event) {
            $by[$event['at']->format('F Y')][] = self::item($event);
        }
        $out = [];
        foreach ($by as $month => $items) {
            $out[] = ['month' => (string) $month, 'items' => $items];
        }

        return $out;
    }

    /**
     * @param  Event  $event
     * @return array{at: HtmlString, label: string, note: string|null}
     */
    private static function item(array $event): array
    {
        $notes = [];
        if ($event['scope'] === HistoryScope::Account) {
            $notes[] = 'account-wide';
        }
        if ($event['agrees'] !== null) {
            $notes[] = 'confirmed by Blizzard';
        }

        return [
            'at' => $event['from'] === null ? Dates::day($event['at']) : Dates::join('between ', Dates::day($event['from']), ' and ', Dates::day($event['at'])),
            'label' => $event['label'],
            'note' => $notes === [] ? null : implode(' · ', $notes),
        ];
    }
}
