<?php

namespace App\View\Character;

use App\Actions\Public\ReadCharacterArmory;
use App\Models\Character;
use App\View\Dates;
use App\View\Format;
use App\View\Pages\PlayerArmory;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Support\Htmlable;

/**
 * The Blizzard modules of /c/{name} (docs/comps/character.html) from the answer of App\Actions\Public\ReadCharacterArmory:
 * the lifetime record beside Scarlet's own figures, the achievements, professions, reputations and collections. A module
 * whose data is missing is null, and the page leaves it out.
 *
 * @phpstan-type Span array{span: string|null, first: bool, last: bool}
 */
final class Armory
{
    private const int REPUTATIONS_SHOWN = 8;

    private const int EXALTED = 7;

    /**
     * @param  array<string, mixed>  $a  the answer of ReadCharacterArmory
     * @param  array{quests: int, kills: int, deaths: int}  $scarlet  the head's own counts
     * @return array<string, mixed>
     */
    public static function data(array $a, array $scarlet, Character $character, string $name): array
    {
        $life = self::lifetime($a, $scarlet, $character, $name);
        $achievements = self::achievements($a);
        $professions = self::professions($a['professions']);
        $reputations = self::reputations($a['reputations']);
        $collections = self::collections($a);

        return [
            'life' => $life,
            'achievements' => $achievements,
            'professions' => $professions,
            'reputations' => $reputations,
            'collections' => $collections,
            'top' => self::spans(['life' => $life, 'achievements' => $achievements]),
            'bottom' => self::spans(['professions' => $professions, 'reputations' => $reputations, 'collections' => $collections]),
        ];
    }

    /**
     * @param  array<string, mixed>  $a  the answer of ReadCharacterArmory
     * @return list<Htmlable>
     */
    public static function headParts(array $a): array
    {
        /** @var array{guild: array{name: string, slug: string, battlenetId: int, rank: int|null}|null, lastLogin: CarbonInterface|null} $a */
        $parts = [];
        if ($a['guild'] !== null) {
            $parts[] = PlayerArmory::guild($a['guild']);
        }
        if ($a['lastLogin'] !== null) {
            $parts[] = Dates::join('Last seen ', Dates::moment($a['lastLogin']));
        }

        return $parts;
    }

    /**
     * @param  array<string, mixed>  $a
     * @param  array{quests: int, kills: int, deaths: int}  $scarlet
     * @return array{state: string|Htmlable, since: string|Htmlable, rows: list<array{name: string, blizzard: string, scarlet: string}>, readout: array{name: string, level: int, at: Htmlable}|null}|null
     */
    private static function lifetime(array $a, array $scarlet, Character $character, string $name): ?array
    {
        if ($a['lifetime'] === []) {
            return null;
        }
        /** @var list<array{id: int, name: string, value: int|float}> $stats */
        $stats = $a['lifetime'];
        $own = [ReadCharacterArmory::STAT_QUESTS => $scarlet['quests'], ReadCharacterArmory::STAT_KILLS => $scarlet['kills'], ReadCharacterArmory::STAT_DEATHS => $scarlet['deaths']];
        $first = $character->first_seen_at;
        $recent = ! $character->whole_life && $first !== null;

        return [
            'state' => $a['statsAt'] === null ? 'Blizzard' : Dates::join('Blizzard, read ', Dates::moment($a['statsAt'])),
            'since' => $character->whole_life ? 'whole life' : ($first === null ? '' : Dates::join('since ', Dates::day($first))),
            'rows' => array_map(fn (array $row): array => [
                'name' => $row['name'],
                'blizzard' => Format::number($row['value']),
                'scarlet' => isset($own[$row['id']]) ? Format::number($own[$row['id']]) : '–',
            ], $stats),
            'readout' => $recent && $character->first_level !== null ? ['name' => $name, 'level' => (int) $character->first_level, 'at' => Dates::day($first)] : null,
        ];
    }

    /**
     * Forever gives every achievement 0 points, so the figure is the count until a character holds points.
     *
     * @param  array<string, mixed>  $a
     * @return array{figure: string, of: string, recent: list<array{at: Htmlable, name: string}>}|null
     */
    private static function achievements(array $a): ?array
    {
        if ($a['points'] === null || $a['count'] === null) {
            return null;
        }

        /** @var list<array{name: string, at: CarbonInterface}> $recent */
        $recent = $a['recent'];

        $points = (int) $a['points'];
        $count = (int) $a['count'];

        return [
            'figure' => Format::number($points > 0 ? $points : $count),
            'of' => $points > 0 ? 'points from '.Format::count($count, 'achievement') : ($count === 1 ? 'achievement' : 'achievements'),
            'recent' => array_map(fn (array $row): array => ['at' => Dates::day($row['at']), 'name' => $row['name']], $recent),
        ];
    }

    /**
     * @param  list<array{name: string, skill: int|null, max: int|null, recipes: int}>|null  $professions
     * @return array{columns: list<array<string, mixed>>, rows: list<array{cells: list<string>}>}|null
     */
    private static function professions(?array $professions): ?array
    {
        if ($professions === null || $professions === []) {
            return null;
        }

        return [
            'columns' => [['label' => 'Profession'], ['label' => 'Skill', 'numeric' => true], ['label' => 'Recipes known', 'numeric' => true]],
            'rows' => array_map(fn (array $row): array => ['cells' => [
                $row['name'],
                $row['skill'] === null || $row['max'] === null ? '–' : Format::number($row['skill']).' / '.Format::number($row['max']),
                $row['recipes'] > 0 ? Format::number($row['recipes']) : '–',
            ]], $professions),
        ];
    }

    /**
     * Blizzard's tier is Scarlet's reaction less one. The strongest standings come first: the higher tier, then the
     * further inside it.
     *
     * @param  list<array{name: string, tier: int, value: int|null, max: int|null}>|null  $reputations
     * @return list<array{who: string, tier: string, progress: string|null, share: float|null}>|null
     */
    private static function reputations(?array $reputations): ?array
    {
        $rows = [];
        foreach ($reputations ?? [] as $row) {
            $tier = Goals::TIERS[$row['tier'] + 1] ?? null;
            if ($tier === null) {
                continue;
            }
            $bar = $row['tier'] < self::EXALTED && $row['value'] !== null && $row['max'] !== null && $row['max'] > 0;
            $share = $bar ? round(max(0, min(1, $row['value'] / $row['max'])) * 100, 1) : null;
            $rows[] = [
                'who' => $row['name'],
                'tier' => $tier,
                'progress' => $bar ? Format::number($row['value']).' / '.Format::number($row['max']) : null,
                'share' => $share,
                'rank' => [$row['tier'], $share ?? 0.0],
            ];
        }
        usort($rows, fn (array $a, array $b): int => $b['rank'] <=> $a['rank'] ?: strcmp($a['who'], $b['who']));

        return $rows === [] ? null : array_map(fn (array $row): array => ['who' => $row['who'], 'tier' => $row['tier'], 'progress' => $row['progress'], 'share' => $row['share']], array_slice($rows, 0, self::REPUTATIONS_SHOWN));
    }

    /**
     * @param  array<string, mixed>  $a
     * @return array{counts: list<array{label: string, value: string}>, titles: string|Htmlable|null, wearing: string|null}|null
     */
    private static function collections(array $a): ?array
    {
        $counts = [];
        foreach (['mounts' => 'Mounts', 'pets' => 'Pets', 'toys' => 'Toys'] as $key => $label) {
            if ($a[$key] !== null) {
                $counts[] = ['label' => $label, 'value' => Format::number($a[$key])];
            }
        }
        $titles = ($a['titles']['count'] ?? 0) > 0 ? $a['titles'] : null;
        if ($counts === [] && $titles === null) {
            return null;
        }
        $wearing = $titles === null || $titles['active'] === null ? null : trim(str_replace('{name}', '', $titles['active']), ' ,');

        return [
            'counts' => $counts,
            'titles' => $titles === null ? null : Format::count($titles['count'], 'title'),
            'wearing' => $wearing === '' ? null : $wearing,
        ];
    }

    /**
     * The width of each module that shows, in the sheet's grammar: a lone one is the full width, two are 7 and 5, three
     * are thirds.
     *
     * @param  array<string, mixed>  $modules
     * @return array<string, Span>
     */
    private static function spans(array $modules): array
    {
        $shown = array_keys(array_filter($modules, fn (mixed $module): bool => $module !== null));
        $spans = match (count($shown)) {
            1 => ['w12'],
            2 => ['w7', 'w5'],
            default => [null, null, null],
        };
        $out = [];
        foreach ($shown as $i => $key) {
            $out[$key] = ['span' => $spans[$i], 'first' => $i === 0, 'last' => $i === count($shown) - 1];
        }

        return $out;
    }
}
