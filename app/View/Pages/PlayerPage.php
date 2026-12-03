<?php

namespace App\View\Pages;

use App\Support\Fights\FightCursor;
use App\Support\Fights\FightUpload;
use App\Support\Fights\GearSlot;
use App\View\Character\History;
use App\View\Dates;
use App\View\Format;
use Illuminate\Support\Carbon;

/** The data of `/players/{Name-Surname}` from the answer of App\Actions\Public\ShowPlayer. */
final class PlayerPage
{
    /**
     * @param  array<string, mixed>  $r  the answer of ShowPlayer
     * @return array<string, mixed>
     */
    public static function from(array $r): array
    {
        /** @var array{id: int, name: string, class: string|null, first: Carbon, last: Carbon, fights: int}|null $player */
        $player = $r['player'];
        /** @var array<string, mixed>|null $held */
        $held = $r['armory'];
        $stored = $player['name'] ?? (string) ($held['name'] ?? '');
        $name = Format::characterName($stored);
        $path = FightRows::playerPath($stored);
        $armory = $held === null ? null : PlayerArmory::from($held, $player, $r['dungeons'], $r['character'], $name);

        return [
            'name' => $name,
            'title' => $name,
            'description' => $armory['description'] ?? $name.' in WoW Forever: the fights logged with them, their latest gear, talents and stats.',
            'class' => $player['class'] ?? null,
            'className' => Format::className($player['class'] ?? null),
            'fights' => $player === null ? '' : Format::count($player['fights'], 'fight'),
            'first' => $player === null ? null : Dates::moment($player['first']),
            'last' => $player === null ? null : Dates::moment($player['last']),
            'armory' => $armory,
            'progression' => $r['history'] === null ? null : History::progression($r['history']),
            'character' => $r['character'] === null ? null : '/c/'.rawurlencode($r['character']),
            'table' => FightRows::table($r['fights'], self::columns(), self::cells(...)),
            'older' => $r['older'] instanceof FightCursor ? $path.'?'.$r['older']->query() : null,
            'newer' => $r['newer'] instanceof FightCursor ? $path.'?'.$r['newer']->query() : null,
            'loadout' => $r['loadout'] === null ? null : self::loadout($r['loadout']),
        ];
    }

    /** @return list<array{label: string, numeric?: bool}> */
    private static function columns(): array
    {
        return [['label' => 'Damage', 'numeric' => true], ['label' => 'DPS', 'numeric' => true], ['label' => 'Healing', 'numeric' => true], ['label' => 'HPS', 'numeric' => true], ['label' => 'Deaths', 'numeric' => true]];
    }

    /**
     * @param  array<string, mixed>  $fight
     * @return list<string>
     */
    private static function cells(array $fight): array
    {
        $figures = $fight['figures'];

        return [
            Format::number($figures['damage']), FightRows::rate($figures['damage'], $fight['seconds']),
            Format::number($figures['healing']), FightRows::rate($figures['healing'], $fight['seconds']),
            Format::number($figures['deaths']),
        ];
    }

    /**
     * @param  array<string, mixed>  $l
     * @return array<string, mixed>
     */
    private static function loadout(array $l): array
    {
        /** @var array<int, array{name: string, quality: int|null}> $items */
        $items = $l['items'];
        /** @var array<int, string> $spells */
        $spells = $l['spells'];

        return [
            'fight' => '/fights/'.$l['fight'],
            'fightName' => FightRows::label(FightUpload::ENCOUNTER, $l['name']),
            'at' => Dates::moment($l['at']),
            'gear' => self::gear($l['gear'], $items),
            'talents' => self::talents($l['talents'], $spells),
            'stats' => self::stats($l['stats']),
        ];
    }

    /**
     * @param  array<int|string, mixed>  $gear
     * @param  array<int, array{name: string, quality: int|null}>  $items
     * @return array{columns: list<array<string, mixed>>, rows: list<array<string, mixed>>}
     */
    private static function gear(array $gear, array $items): array
    {
        $slots = array_filter($gear, 'is_array');
        usort($slots, fn (array $a, array $b): int => (int) ($a['slot'] ?? 0) <=> (int) ($b['slot'] ?? 0));

        return [
            'columns' => [['label' => 'Slot'], ['label' => 'Item'], ['label' => 'Enchant'], ['label' => 'Gems'], ['label' => 'Bonus']],
            'rows' => array_map(function (array $slot) use ($items): array {
                $item = (int) ($slot['item'] ?? 0);
                $quality = $items[$item]['quality'] ?? null;
                $gems = array_map(fn (mixed $gem): string => $items[(int) $gem]['name'] ?? 'Item '.(int) $gem, (array) ($slot['gems'] ?? []));
                $bonus = array_map('strval', (array) ($slot['bonus'] ?? []));

                return ['cells' => [
                    GearSlot::tryFrom((int) ($slot['slot'] ?? 0))?->label() ?? 'Slot '.(int) ($slot['slot'] ?? 0),
                    ['text' => $items[$item]['name'] ?? 'Item '.$item, 'href' => '/items/'.$item, 'class' => $quality === null ? null : 'q'.$quality],
                    ($slot['enchant'] ?? '') === '' || ($slot['enchant'] ?? null) === null ? '–' : 'Enchant '.$slot['enchant'],
                    $gems === [] ? '–' : implode(', ', $gems),
                    $bonus === [] ? '–' : implode(', ', $bonus),
                ]];
            }, $slots),
        ];
    }

    /**
     * @param  list<array{spell: int|null, rank: int}>  $talents
     * @param  array<int, string>  $names
     * @return array{columns: list<array<string, mixed>>, rows: list<array<string, mixed>>}
     */
    private static function talents(array $talents, array $names): array
    {
        return [
            'columns' => [['label' => 'Talent'], ['label' => 'Rank', 'numeric' => true]],
            'rows' => array_map(fn (array $t): array => ['cells' => [
                $t['spell'] === null ? 'Talent' : ['text' => $names[$t['spell']] ?? 'Spell '.$t['spell'], 'href' => '/spells/'.$t['spell']],
                Format::number($t['rank']),
            ]], $talents),
        ];
    }

    /**
     * The log gives the numbers with no labels, so each is `Stat <n>` and the last is armor.
     *
     * @param  array<int|string, int>  $stats
     * @return array{columns: list<array<string, mixed>>, rows: list<array<string, mixed>>}
     */
    private static function stats(array $stats): array
    {
        $rows = [];
        $values = array_values($stats);
        foreach ($values as $i => $value) {
            $rows[] = ['cells' => [$i === array_key_last($values) ? 'Armor' : 'Stat '.($i + 1), Format::number($value)]];
        }

        return ['columns' => [['label' => 'Stat'], ['label' => 'Value', 'numeric' => true]], 'rows' => $rows];
    }
}
