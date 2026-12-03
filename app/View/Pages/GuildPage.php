<?php

namespace App\View\Pages;

use App\Actions\Public\ShowGuild;
use App\Support\GuildSort;
use App\Support\PlayerClass;
use App\Support\PlayerRace;
use App\View\Dates;
use App\View\Format;
use Illuminate\Support\Carbon;

/** The data of `/guilds/{slug}` from the answer of App\Actions\Public\ShowGuild. */
final class GuildPage
{
    private const string EVERY_CLASS = 'Every class';

    /**
     * @param  array<string, mixed>  $r  the answer of ShowGuild
     * @return array<string, mixed>
     */
    public static function from(array $r, GuildSort $sort, bool $descending, ?PlayerClass $class): array
    {
        /** @var array{segment: string, name: string, faction: string|null, ruleset: string|null, roster_at: Carbon|null} $guild */
        $guild = $r['guild'];
        $path = '/guilds/'.rawurlencode($guild['segment']);
        $link = fn (GuildSort $by, bool $down, ?PlayerClass $of, int $page = 1): string => self::url($path, $by, $down, $of, $page);
        $members = (int) $r['members'];
        $faction = $guild['faction'] === null ? null : ucfirst($guild['faction']);

        return [
            'name' => $guild['name'],
            'title' => $guild['name'],
            'description' => $guild['name'].' in WoW Forever: '.($faction === null ? '' : $faction.' guild, ').Format::count($members, 'member').' by class, level and rank.',
            'faction' => $faction,
            'ruleset' => $guild['ruleset'],
            'members' => Format::count($members, 'member'),
            'read' => $guild['roster_at'] === null ? null : Dates::moment($guild['roster_at']),
            'empty' => $members === 0,
            'figures' => [
                ['label' => 'Members', 'value' => Format::number($members)],
                ['label' => 'Level 60s', 'value' => Format::number($r['cap'])],
                ['label' => 'Public on Scarlet', 'value' => Format::number($r['public'])],
                ['label' => 'Classes', 'value' => Format::number(count($r['classes']))],
            ],
            'classes' => self::classes($r['classes'], $members),
            'filter' => self::filter($r['classes'], $class, $link, $sort, $descending),
            'columns' => self::columns($sort, $descending, $class, $link),
            'rows' => array_map(self::row(...), $r['rows']),
            'pager' => Pager::of($r['page'], ShowGuild::PER_PAGE, $r['shown'], count($r['rows']), fn (int $page): string => $link($sort, $descending, $class, $page)),
        ];
    }

    /**
     * @param  array<string, int>  $counts
     * @return list<array{class: string, label: string, count: int, share: string}>
     */
    private static function classes(array $counts, int $members): array
    {
        return array_map(fn (string $class, int $count): array => [
            'class' => $class,
            'label' => PlayerClass::from($class)->label(),
            'count' => $count,
            'share' => Format::percent($count / max(1, $members)),
        ], array_keys($counts), $counts);
    }

    /**
     * @param  array<string, int>  $counts
     * @return array{selected: string, options: list<array{string, string}>}
     */
    private static function filter(array $counts, ?PlayerClass $class, callable $link, GuildSort $sort, bool $descending): array
    {
        $options = [[self::EVERY_CLASS, $link($sort, $descending, null)]];
        foreach (array_keys($counts) as $value) {
            $options[] = [PlayerClass::from($value)->label(), $link($sort, $descending, PlayerClass::from($value))];
        }

        return ['selected' => $class?->label() ?? self::EVERY_CLASS, 'options' => $options];
    }

    /** @return list<array{label: string, href: string, on: bool, sort: ?string, numeric: bool, class: ?string}> */
    private static function columns(GuildSort $sort, bool $descending, ?PlayerClass $class, callable $link): array
    {
        return array_map(function (GuildSort $by) use ($sort, $descending, $class, $link): array {
            $on = $by === $sort;

            return [
                'label' => $by->label().($on ? ($descending ? ' ↓' : ' ↑') : ''),
                'href' => $link($by, $on ? ! $descending : $by->descendsFirst(), $class),
                'on' => $on,
                'sort' => $on ? ($descending ? 'descending' : 'ascending') : null,
                'numeric' => $by === GuildSort::Level,
                'class' => $by === GuildSort::Race ? 'race' : null,
            ];
        }, GuildSort::cases());
    }

    /**
     * @param  array{name: string, level: int, class: PlayerClass|null, race: PlayerRace|null, rank: int|null, scarlet: string|null}  $member
     * @return array<string, mixed>
     */
    private static function row(array $member): array
    {
        return [
            'class' => $member['class']?->value,
            'low' => $member['level'] < 10,
            'name' => Format::characterName($member['name']),
            'href' => $member['scarlet'] === null ? FightRows::playerPath($member['name']) : '/c/'.rawurlencode($member['scarlet']),
            'scarlet' => $member['scarlet'] !== null,
            'level' => (string) $member['level'],
            'className' => $member['class']?->label() ?? '',
            'race' => $member['race']?->label() ?? '',
            'rank' => match ($member['rank']) {
                null => '–',
                0 => 'Guild Master',
                default => 'Rank '.$member['rank'],
            },
        ];
    }

    private static function url(string $path, GuildSort $sort, bool $descending, ?PlayerClass $class, int $page): string
    {
        $query = array_filter([
            'sort' => $sort === GuildSort::Rank && ! $descending ? null : $sort->value,
            'dir' => $descending === $sort->descendsFirst() ? null : ($descending ? 'desc' : 'asc'),
            'class' => $class?->slug(),
            'page' => $page > 1 ? (string) $page : null,
        ], fn (?string $value): bool => $value !== null);

        return $path.($query === [] ? '' : '?'.http_build_query($query));
    }
}
