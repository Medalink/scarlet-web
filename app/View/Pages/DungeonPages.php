<?php

namespace App\View\Pages;

use App\Actions\Public\DungeonRunSeries;
use App\Support\CreatureClass;
use App\Support\ItemIcons;
use App\Support\KillerKind;
use App\Support\PageScope;
use App\Support\RateEstimate;
use App\View\Charts;
use App\View\Format;
use App\View\ItemTypes;

/**
 * The data of the dungeons page and of a dungeon's page (docs/comps/dungeons.html, dungeon.html) from the answers of
 * App\Actions\Public\DungeonIndex and DungeonRecord.
 */
final class DungeonPages
{
    /**
     * @param  array<string, mixed>  $r  the answer of DungeonIndex
     * @return array<string, mixed>
     */
    public static function index(array $r): array
    {
        /** @var PageScope $scope */
        $scope = $r['scope'];
        /** @var list<array<string, mixed>> $instances */
        $instances = $r['instances'];
        $cards = array_map(self::card(...), $instances);
        $raids = array_values(array_filter($cards, fn (array $card): bool => $card['raid']));
        $dungeons = array_values(array_filter($cards, fn (array $card): bool => ! $card['raid']));

        return [
            'sub' => Format::count(count($dungeons), 'dungeon').' and '.Format::count(count($raids), 'raid'),
            'filters' => Filters::onPage($scope, self::rulesets($r), '/dungeons'),
            'groups' => array_values(array_filter([
                $dungeons === [] ? null : ['id' => 'h-dungeons', 'heading' => 'Dungeons', 'cards' => $dungeons],
                $raids === [] ? null : ['id' => 'h-raids', 'heading' => 'Raids', 'cards' => $raids],
            ])),
        ];
    }

    /**
     * @param  array<string, mixed>  $r  the answer of DungeonRecord
     * @return array<string, mixed>
     */
    public static function show(array $r): array
    {
        /** @var PageScope $scope */
        $scope = $r['scope'];
        /** @var array<string, mixed>|null $runs */
        $runs = $r['runs'];
        /** @var list<array<string, mixed>> $bosses */
        $bosses = $r['bosses'];
        /** @var list<array<string, mixed>> $killers */
        $killers = $r['killers'];
        /** @var list<array<string, mixed>> $creatures */
        $creatures = $r['creatures'];
        /** @var list<array<string, mixed>> $floors */
        $floors = $r['floors'];
        /** @var array<string, mixed> $places */
        $places = $r['places'];
        $instance = (int) $r['instance'];
        $count = $runs === null ? 0 : (int) $runs['runs'];
        $topKills = $killers === [] ? 1 : max(1, (int) $killers[0]['deaths']);

        return [
            'instance' => $instance,
            'name' => $r['name'],
            'sub' => self::sub($r),
            'filters' => Filters::onPage($scope, self::rulesets($r), '/dungeons/'.$instance),
            'figures' => self::figures($runs, $bosses),
            'times' => $r['series'] === null ? null : self::times($r['series'], (bool) $r['raid']),
            'perDay' => $r['series'] === null ? null : self::perDay($r['series']),
            'step' => ($r['raid'] ? DungeonRunSeries::RAID_STEP : DungeonRunSeries::DUNGEON_STEP) / 60,
            'bosses' => self::bosses($bosses, $count),
            'wings' => self::wings($r['wingRuns']),
            'loot' => ['rows' => LootRows::items($r['loot'], false), 'href' => '/loot?zone=-'.$instance, 'label' => 'All loot in '.$r['name']],
            'creatures' => self::creatures($creatures),
            'killers' => array_map(fn (array $row): array => [
                'label' => (string) $row['killer'], 'value' => Format::number($row['deaths']), 'share' => (int) $row['deaths'] / $topKills * 100,
                'href' => $row['kind'] === KillerKind::Creature->value && $row['npc_id'] !== null ? '/creatures/'.$row['npc_id'] : null,
            ], $killers),
            'floors' => self::floors($floors, (string) $r['name']),
            'unplaced' => array_map(fn (array $boss): array => ['label' => (string) $boss['name'], 'href' => $boss['npc_id'] === null ? null : '/creatures/'.$boss['npc_id']], $r['unplaced']),
            'places' => [
                'url' => '/dungeons/'.$instance.'/places',
                'kills' => (int) $places['kills'],
                'creatures' => $places['creatures'],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $instance  a row of DungeonIndex
     * @return array<string, mixed>
     */
    private static function card(array $instance): array
    {
        /** @var array<string, mixed>|null $runs */
        $runs = $instance['runs'];
        /** @var array{0: int, 1: int}|null $levels */
        $levels = $instance['levels'];
        $count = $runs === null ? 0 : (int) $runs['runs'];

        return [
            'href' => '/dungeons/'.$instance['instance'],
            'name' => $instance['name'],
            'raid' => (bool) $instance['raid'],
            'floor' => $instance['floor'],
            'levels' => $levels === null ? null : Format::range($levels[0], $levels[1]),
            'facts' => $runs === null ? ['No runs recorded yet'] : array_values(array_filter([
                Format::count($count, 'run'),
                Format::count($runs['characters'], 'character'),
                'Median '.Format::duration((float) $runs['median']),
                (int) $runs['deaths'] === 0 ? null : Format::number((int) $runs['deaths'] / $count, 1).' deaths a run',
            ])),
        ];
    }

    /** @param  array<string, mixed>  $r */
    private static function sub(array $r): string
    {
        /** @var array<string, mixed>|null $runs */
        $runs = $r['runs'];
        /** @var array{0: int, 1: int}|null $levels */
        $levels = $r['levels'];
        /** @var list<string> $wings */
        $wings = $r['wings'];
        $parts = array_values(array_filter([
            ($r['raid'] ? 'Raid' : 'Dungeon').($levels === null ? '' : ', '.lcfirst(Format::range($levels[0], $levels[1]))),
            $wings === [] ? null : 'Wings: '.implode(', ', $wings),
            $runs === null ? Format::TOO_FEW.' ran it yet' : Format::count($runs['runs'], 'run').' by '.Format::count($runs['characters'], 'character'),
        ]));

        return implode('. ', $parts).'.';
    }

    /**
     * @param  array<string, mixed>|null  $runs
     * @param  list<array<string, mixed>>  $bosses
     * @return list<array<string, mixed>>
     */
    private static function figures(?array $runs, array $bosses): array
    {
        $count = $runs === null ? 0 : (int) $runs['runs'];
        $none = ['value' => '–', 'count' => null, 'unit' => null];
        $few = ['value' => '–', 'count' => null, 'unit' => Format::TOO_FEW];
        $tiles = [
            ['label' => 'Runs', ...($runs === null ? $few : ['value' => Format::number($count), 'count' => $count, 'unit' => null])],
            ['label' => 'Characters', ...($runs === null ? $few : ['value' => Format::number($runs['characters']), 'count' => (int) $runs['characters'], 'unit' => null])],
            ['label' => 'Median clear time', ...($runs === null ? $none : ['value' => Format::duration((float) $runs['median']), 'count' => null, 'unit' => null])],
            ['label' => 'Middle half', ...($runs === null ? $none : ['value' => Format::duration((float) $runs['q1']).' to '.Format::duration((float) $runs['q3']), 'count' => null, 'unit' => null])],
            ['label' => 'Bosses a run', ...($runs === null ? $none : ['value' => Format::number((int) $runs['bosses'] / $count, 1), 'count' => null, 'unit' => $bosses === [] ? null : 'of '.count($bosses)])],
            ['label' => 'Deaths a run', ...($runs === null ? $none : ['value' => Format::number((int) $runs['deaths'] / $count, 2), 'count' => null, 'unit' => null])],
        ];

        return $tiles;
    }

    /**
     * @param  array{step: int, times: array<int, int>, days: array<string, int>}  $series
     * @return array<string, mixed>
     */
    private static function times(array $series, bool $raid): array
    {
        $step = $series['step'];
        $bins = DungeonRunSeries::BINS;
        $data = $say = [];
        for ($bin = 0; $bin <= $bins; $bin++) {
            $runs = $series['times'][$bin] ?? 0;
            $data[] = [$bin, $runs];
            $from = Format::duration($bin * $step);
            $say[] = Format::line($bin === $bins ? 'Over '.$from : $from.' to '.Format::duration(($bin + 1) * $step), ': '.Format::count($runs, 'run'));
        }
        $axis = Axis::nice((float) max(array_column($data, 1)), 3);
        $every = $raid ? 4 : 6;
        $ticks = [];
        for ($bin = 0; $bin <= $bins; $bin += $every) {
            $ticks[] = [$bin, Format::duration($bin * $step)];
        }

        return Charts::bars(['w' => 480, 'h' => 250, 'x0' => -1, 'x1' => $bins + 1, 'y1' => $axis['max'], 'yt' => Charts::ticks($axis['ticks']), 'xt' => $ticks], $data, '', $say);
    }

    /**
     * @param  array{step: int, times: array<int, int>, days: array<string, int>}  $series
     * @return array<string, mixed>
     */
    private static function perDay(array $series): array
    {
        $days = DungeonRunSeries::DAYS;
        $first = now('UTC')->startOfDay()->subDays($days);
        $data = $say = $ticks = [];
        for ($day = 0; $day <= $days; $day++) {
            $date = $first->copy()->addDays($day);
            $runs = $series['days'][$date->toDateString()] ?? 0;
            $data[] = [$day, $runs];
            $say[] = Format::line($date->format('M j'), ': '.Format::count($runs, 'run'));
            if ($day % 14 === 0) {
                $ticks[] = [$day, $date->format('M j')];
            }
        }
        $axis = Axis::nice((float) max(array_column($data, 1)), 3);

        return Charts::bars(['w' => 480, 'h' => 250, 'x0' => -1, 'x1' => $days + 1, 'y1' => $axis['max'], 'yt' => Charts::ticks($axis['ticks']), 'xt' => $ticks], $data, '', $say);
    }

    /**
     * Each boss as a table row with the loot it dropped in a collapsed row of its own. The kill rate is the kills over
     * the runs, at most 100%, and a drop rate the drops over the kills of every ruleset.
     *
     * @param  list<array<string, mixed>>  $bosses
     * @return list<array<string, mixed>>
     */
    private static function bosses(array $bosses, int $runs): array
    {
        $icons = array_filter(ItemIcons::icons(array_map(fn (int $id): int => $id, array_merge([], ...array_map(fn (array $boss): array => array_column($boss['drops'], 'item_id'), $bosses)))));

        return array_map(function (array $boss) use ($icons, $runs): array {
            $name = ['text' => $boss['name'], 'href' => $boss['drops'] === [] || $boss['encounter_id'] === null ? null : '/encounters/'.$boss['encounter_id']];
            $fights = $boss['kills'] + $boss['wipes'];
            $row = ['cells' => [
                $name,
                Format::number($boss['kills']),
                Format::number($boss['characters']),
                $runs === 0 || $boss['kills'] === 0 ? '–' : Format::percent(min(1, $boss['kills'] / $runs)),
                $boss['wipes'] === 0 ? '–' : Format::number($boss['wipes']).' ('.Format::percent($boss['wipes'] / $fights).')',
                $boss['median_ms'] === null ? '–' : Format::duration($boss['median_ms'] / 1000),
                $boss['drops'] === [] ? '–' : Format::count(count($boss['drops']), 'item'),
            ]];
            if ($boss['drops'] === []) {
                return $row;
            }

            return [...$row, 'detail' => [
                'summary' => 'Loot from '.$boss['name'],
                'columns' => [['label' => 'Item'], ['label' => 'Dropped', 'numeric' => true], ['label' => 'Drop rate'], ['label' => 'Of kills', 'numeric' => true]],
                'rows' => array_map(function (array $drop) use ($boss, $icons): array {
                    $estimate = RateEstimate::of($drop['dropped'], $boss['drop_kills']);

                    return ['cells' => [
                        ['icon' => $icons[$drop['item_id']] ?? null, 'text' => $drop['item'], 'href' => '/items/'.$drop['item_id'], 'class' => ItemTypes::quality($drop['quality'])],
                        Format::number($drop['dropped']),
                        ['rate' => $estimate, 'counts' => true],
                        Format::number($boss['drop_kills']),
                    ]];
                }, $boss['drops']),
            ]];
        }, $bosses);
    }

    /**
     * @param  list<array<string, mixed>>  $creatures
     * @return list<array{cells: list<array<string, mixed>|string>}>
     */
    private static function creatures(array $creatures): array
    {
        return array_map(function (array $row): array {
            $class = $row['classification'] === null ? null : CreatureClass::tryFrom((string) $row['classification']);

            return ['cells' => [
                ['text' => (string) ($row['name'] ?? 'Creature '.$row['npc_id']), 'href' => '/creatures/'.$row['npc_id']],
                Format::creatureLevel($row['level_min'] === null ? null : (int) $row['level_min'], $row['level_max'] === null ? null : (int) $row['level_max']) ?: '–',
                $class === null || $class === CreatureClass::Normal ? '–' : $class->label(),
                (int) $row['kills'] === 0 ? '–' : Format::number((int) $row['kills']),
                $row['sightings'] === null ? '–' : Format::number((int) $row['sightings']),
                (int) $row['looted'] === 0 ? '–' : Format::number((int) $row['looted']),
            ]];
        }, $creatures);
    }

    /**
     * @param  list<array<string, mixed>>  $wings
     * @return list<array{cells: list<string>}>
     */
    private static function wings(array $wings): array
    {
        return array_map(fn (array $row): array => ['cells' => [
            (string) $row['wing'],
            Format::number($row['runs']),
            Format::number($row['characters']),
            $row['median'] === null ? '–' : Format::duration((float) $row['median']),
        ]], $wings);
    }

    /**
     * The floor pictures for the map: one tab and one picture a floor, each boss a numbered pin at a share of the
     * picture and a row of the list under it. A floor with no name of its own takes the dungeon's, or its number.
     *
     * @param  list<array<string, mixed>>  $floors
     * @return list<array<string, mixed>>
     */
    private static function floors(array $floors, string $dungeon): array
    {
        return array_map(fn (array $floor, int $n): array => [
            'label' => $floor['name'] ?? (count($floors) === 1 ? $dungeon : 'Floor '.($n + 1)),
            'src' => $floor['src'], 'width' => $floor['width'], 'height' => $floor['height'], 'credit' => $floor['credit'], 'plan' => $floor['plan'],
            'across' => $floor['yards']['across'] ?? null,
            'bosses' => array_map(fn (array $boss): array => [
                'label' => (string) $boss['name'], 'href' => $boss['npc_id'] === null ? null : '/creatures/'.$boss['npc_id'],
                'left' => round((float) $boss['x'] * 100, 2), 'top' => round((float) $boss['y'] * 100, 2),
            ], $floor['bosses']),
        ], $floors, array_keys($floors));
    }

    /**
     * @param  array<string, mixed>  $r
     * @return list<array{id: int, slug: string, label: string, kind: string|null}>
     */
    private static function rulesets(array $r): array
    {
        /** @var list<array{id: int, slug: string, label: string, kind: string|null}> $rulesets */
        $rulesets = $r['rulesets'];

        return $rulesets;
    }
}
