<?php

namespace App\View\Pages;

use App\Support\ClassPage\ClassIcons;
use App\Support\ClassPage\ClassPage;
use App\Support\ClassPage\IconMap;
use App\View\Dates;
use App\View\Format;
use App\View\Sc\ClassColor;

/** The Death Replay page of docs/DESIGN.md (Hardcore memorial) from the answer of App\Actions\Public\HardcoreReplay. */
final class HardcoreReplayPage
{
    public const string NO_POSITION = 'No position was recorded for this death.';

    public const string NO_HITS = 'No hits were recorded before this death.';

    public const string NO_TALENTS = 'No talents were recorded for this character.';

    public const string NOT_RECORDED = 'Not recorded';

    /**
     * @param  array<string, mixed>  $r  the answer of HardcoreReplay
     * @return array<string, mixed>
     */
    public static function data(array $r): array
    {
        $character = $r['character'];
        $page = $r['class'];
        $sessions = $r['sessions'];
        $gained = $r['level'] !== null && $sessions['first_level'] !== null ? max(0, $r['level'] - $sessions['first_level']) : null;

        return [
            'name' => Format::characterName($character->name),
            'href' => '/c/'.rawurlencode($character->name),
            'canonical' => '/hardcore-deaths/'.rawurlencode($character->name),
            'color' => ClassColor::of($character->class),
            'line' => Format::character($r['level'], $character->race, $character->class),
            'level' => $r['level'],
            'map' => $r['position'] === null ? null : MapSpec::marked([['kind' => 'death', 'label' => '', 'u' => (float) $r['position']['u'], 'v' => (float) $r['position']['v']]]),
            'where' => $r['zone'] === null ? null : 'Died in '.$r['zone'],
            'hitColumns' => [['label' => 'Hit'], ['label' => 'Damage', 'numeric' => true], ['label' => 'From'], ['label' => 'Health after', 'numeric' => true]],
            'hits' => array_map(fn (array $hit): array => [
                'class' => $hit['killing'] ? 'me' : null,
                'cells' => [
                    $hit['killing'] ? 'Killing blow' : 'Hit',
                    $hit['amount'] === null ? '' : Format::number($hit['amount']),
                    $hit['spell'] === null ? $hit['source'] : $hit['spell'].' from '.$hit['source'],
                    $hit['hp'] === null ? '' : Format::number($hit['hp']).($hit['max_hp'] === null ? '' : ' of '.Format::number($hit['max_hp'])),
                ],
            ], $r['hits']),
            'facts' => [
                ['Time played', $sessions['played_ms'] > 0 ? Format::duration($sessions['played_ms'] / 1000) : self::NOT_RECORDED],
                ['Levels gained', $gained === null ? self::NOT_RECORDED : Format::number($gained)],
                ['Kills', Format::number($sessions['kills'])],
                ['Quests', Format::number($sessions['quests'])],
                ['Dungeon runs', Format::number($sessions['dungeon_runs'])],
                ['Killed by', $r['killer'] ?? self::NOT_RECORDED],
                ['Date', Dates::day($r['at'])],
            ],
            'talents' => $page instanceof ClassPage ? $page->talents : [],
            'icons' => $page instanceof ClassPage && $page->talents !== [] ? ClassIcons::of($page) : new IconMap([]),
        ];
    }
}
