<?php

namespace App\View\Pages;

use App\Models\BnetGuild;
use App\View\Dates;
use App\View\Format;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;

/** The parts of `/players/{Name-Surname}` that Blizzard's data adds, from the `armory` of App\Actions\Public\ShowPlayer. */
final class PlayerArmory
{
    /**
     * @param  array<string, mixed>  $a  the `armory` of ShowPlayer's answer
     * @param  array{first: Carbon, last: Carbon, fights: int}|null  $player  the combatant, null for a name with no fights
     * @return array<string, mixed>
     */
    public static function from(array $a, ?array $player, int $dungeons, ?string $character, string $name): array
    {
        return [
            'profile' => $a['profile'],
            'class' => $a['class'],
            'avatar' => $a['avatar'] === null ? null : ['src' => $a['avatar'], 'alt' => 'Avatar of '.$name],
            'facts' => self::facts($a, $character),
            'description' => self::description($a, $name),
            'totals' => $player === null ? null : [
                ['label' => 'Fights logged', 'value' => Format::number($player['fights'])],
                ['label' => 'Dungeons', 'value' => Format::number($dungeons)],
                ['label' => 'First logged', 'value' => Dates::day($player['first'])],
                ['label' => 'Last logged', 'value' => Dates::day($player['last'])],
            ],
            'gear' => $a['gear'] === null ? null : self::gear($a['gear']),
            'talents' => $a['talents'] === null ? null : self::talents($a['talents']),
        ];
    }

    /**
     * The head's line, each part a string or markup: the character, then what is known of faction, ruleset, guild and when.
     *
     * @param  array<string, mixed>  $a
     * @return list<string|Htmlable>
     */
    private static function facts(array $a, ?string $character): array
    {
        $who = array_filter([$a['level'] === null ? null : 'Level '.$a['level'], $a['race'], $a['className']]);
        $parts = [];
        if ($who !== []) {
            $class = $a['class'] === null ? '' : ' data-class="'.e($a['class']).'"';
            $parts[] = new HtmlString('<span'.$class.'><i class="dotc" aria-hidden="true"></i>'.e(implode(' ', $who)).'</span>');
        }
        array_push($parts, ...array_values(array_filter([$a['faction'], $a['ruleset']])));
        if ($a['guild'] !== null) {
            $parts[] = self::guild($a['guild']);
        }
        if ($a['lastLogin'] !== null) {
            $parts[] = Dates::join('Last seen ', Dates::moment($a['lastLogin']));
        }
        if ($a['rosterAt'] !== null) {
            $parts[] = Dates::join('Guild roster read ', Dates::moment($a['rosterAt']));
        }
        if ($character !== null) {
            $parts[] = new HtmlString('<a href="/c/'.e(rawurlencode($character)).'">Character page</a>');
        }

        return $parts;
    }

    /** @param  array{name: string, slug: string, battlenetId: int, rank: int|null}  $guild */
    private static function guild(array $guild): HtmlString
    {
        $name = '<a href="'.e(BnetGuild::pathOf($guild['battlenetId'], $guild['slug'])).'">'.e($guild['name']).'</a>';

        return new HtmlString($name.($guild['rank'] === null ? '' : ', rank '.e((string) $guild['rank'])));
    }

    /** @param  array<string, mixed>  $a */
    private static function description(array $a, string $name): string
    {
        $who = trim(implode(' ', array_filter([$a['level'] === null ? null : 'level '.$a['level'], $a['race'], $a['className']])));

        return $name.($who === '' ? '' : ', '.$who.',').' in WoW Forever: '.($a['profile'] ? 'their gear, talents and the fights logged with them.' : 'their guild and the fights logged with them.');
    }

    /**
     * @param  array{at: Carbon|null, rows: list<array{slot: string, item: int, name: string, quality: int|null, level: int|null}>, average: int|null, counted: int}  $gear
     * @return array<string, mixed>
     */
    private static function gear(array $gear): array
    {
        $levels = $gear['counted'] > 0;

        return [
            'state' => $gear['at'] === null ? 'Blizzard' : Dates::join('Blizzard, read ', Dates::moment($gear['at'])),
            'columns' => [['label' => 'Slot'], ['label' => 'Item'], ...($levels ? [['label' => 'Item level', 'numeric' => true]] : [])],
            'rows' => array_map(fn (array $row): array => ['cells' => [
                $row['slot'],
                ['text' => $row['name'], 'href' => '/items/'.$row['item'], 'class' => $row['quality'] === null ? null : 'q'.$row['quality']],
                ...($levels ? [$row['level'] === null ? '–' : Format::number($row['level'])] : []),
            ]], $gear['rows']),
            'average' => $gear['average'] === null ? null : [Format::number($gear['average']), ' over '.Format::count($gear['counted'], 'item').'.'],
        ];
    }

    /**
     * @param  array{trees: list<array{name: string, points: int}>, spent: int, total: int}  $talents
     * @return array<string, mixed>
     */
    private static function talents(array $talents): array
    {
        $most = max(1, ...array_column($talents['trees'], 'points'));

        return [
            'rows' => array_map(fn (array $tree): array => ['label' => $tree['name'], 'value' => Format::count($tree['points'], 'point'), 'share' => $tree['points'] / $most * 100], $talents['trees']),
            'spent' => Format::number($talents['spent']),
            'total' => Format::number($talents['total']),
        ];
    }
}
