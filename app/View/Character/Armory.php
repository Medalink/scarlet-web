<?php

namespace App\View\Character;

use App\View\Dates;
use App\View\Format;
use App\View\Pages\PlayerArmory;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Support\Htmlable;

/**
 * The Blizzard modules of /c/{name} (docs/comps/character.html) from the answer of App\Actions\Public\ReadCharacterArmory:
 * the achievements count and the collections. A module
 * whose data is missing is null, and the page leaves it out.
 *
 * @phpstan-type Span array{span: string|null, first: bool, last: bool}
 */
final class Armory
{
    /**
     * @param  array<string, mixed>  $a  the answer of ReadCharacterArmory
     * @return array<string, mixed>
     */
    public static function data(array $a): array
    {
        $achievements = self::achievements($a);
        $collections = self::collections($a);

        return [
            'achievements' => $achievements,
            'collections' => $collections,
            'spans' => self::spans(['achievements' => $achievements, 'collections' => $collections]),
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
     * Forever gives every achievement 0 points, so the figure is the count until a character holds points.
     *
     * @param  array<string, mixed>  $a
     * @return array{figure: string, of: string}|null
     */
    private static function achievements(array $a): ?array
    {
        if ($a['points'] === null || $a['count'] === null) {
            return null;
        }

        $points = (int) $a['points'];
        $count = (int) $a['count'];

        return [
            'figure' => Format::number($points > 0 ? $points : $count),
            'of' => $points > 0 ? 'points from '.Format::count($count, 'achievement') : ($count === 1 ? 'achievement' : 'achievements'),
        ];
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
