<?php

namespace App\View\Pages;

use App\View\Format;

/**
 * The data of the encounter page from the answer of App\Actions\Public\EncounterRecord and the fights of
 * App\Actions\Public\EncounterFights.
 */
final class EncounterPage
{
    /**
     * @param  array<string, mixed>  $r  the answer of EncounterRecord
     * @param  list<array<string, mixed>>  $fights  the answer of EncounterFights
     * @return array<string, mixed>
     */
    public static function from(array $r, array $fights): array
    {
        /** @var list<array{encounter_id: int, item_id: int, dropped: int, characters: int, item: string}> $drops */
        $drops = $r['drops'];
        $sub = $drops === []
            ? 'No drops recorded yet.'
            : Format::count(array_sum(array_column($drops, 'dropped')), 'item').' dropped, of '.Format::count(count($drops), 'kind').'.';

        return [
            'id' => $r['id'],
            'sub' => $fights === [] ? $sub : $sub.' '.Format::count(count($fights), 'logged fight').' shown.',
            'hasDrops' => $drops !== [],
            'rows' => array_map(fn (array $drop): array => ['cells' => [
                ['text' => $drop['item'], 'href' => '/items/'.$drop['item_id']],
                Format::number($drop['dropped']),
                Format::number($drop['characters']),
            ]], $drops),
            'fights' => $fights === [] ? null : FightRows::table($fights, FightRows::crowdColumns(), FightRows::crowd(...)),
        ];
    }
}
