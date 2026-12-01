<?php

namespace App\View\Pages;

use App\View\Dates;
use App\View\Format;
use App\View\Sc\ClassColor;
use Illuminate\Support\HtmlString;

/** The Death Replay cards of docs/DESIGN.md (Hardcore memorial) from the answer of App\Actions\Public\HardcoreFallen. */
final class HardcoreFallenPage
{
    public const string EMPTY = 'No fallen hardcore character has a public page yet.';

    /**
     * @param  list<array{name: string, class: string|null, race: string|null, level: int|null, zone: string|null, killer: string|null, at: string}>  $fallen
     * @return list<array{name: string, href: string, color: string, who: string, where: string|null, killer: string|null, date: HtmlString}>
     */
    public static function cards(array $fallen): array
    {
        return array_map(fn (array $one): array => [
            'name' => Format::characterName($one['name']),
            'href' => '/hardcore-deaths/'.rawurlencode($one['name']),
            'color' => ClassColor::of($one['class']),
            'who' => Format::character($one['level'], $one['race'], $one['class']),
            'where' => $one['zone'] === null ? null : 'Died in '.$one['zone'],
            'killer' => $one['killer'] === null ? null : 'Killed by '.$one['killer'],
            'date' => Dates::day($one['at']),
        ], $fallen);
    }
}
