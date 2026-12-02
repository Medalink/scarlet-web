<?php

namespace App\View\Pages;

use App\Support\Fights\FightUpload;
use App\View\Dates;
use App\View\Format;

/** The data of `/fights/{id}` from the answer of App\Actions\Public\ShowFight. */
final class FightPage
{
    /**
     * @param  array<string, mixed>  $r  the answer of ShowFight
     * @return array<string, mixed>
     */
    public static function from(array $r): array
    {
        /** @var array<string, mixed> $fight */
        $fight = $r['fight'];
        /** @var array{spell: array<int, string>, npc: array<int, string>} $names */
        $names = $r['names'];
        $seconds = $fight['seconds'];
        $label = FightRows::label($fight['kind'], $fight['name']);

        return [
            'id' => $fight['id'],
            'title' => $label,
            'description' => $label.' in WoW Forever: who took part, what each player did and how it ended.',
            'instance' => FightRows::instance($fight['instance']),
            'at' => Dates::moment($fight['at']),
            'length' => FightRows::length($seconds),
            'result' => FightRows::result($fight['kind'], $fight['success']),
            'uploads' => Format::count($fight['uploads'], 'upload'),
            'encounter' => $fight['kind'] === FightUpload::ENCOUNTER,
            'players' => self::players($r['players'], $seconds),
            'creatures' => self::creatures($r['creatures'], $names['npc']),
            'details' => array_map(fn (array $player): array => self::detail($player, $names), $r['players']),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $players
     * @return array{columns: list<array<string, mixed>>, rows: list<array<string, mixed>>}
     */
    private static function players(array $players, ?float $seconds): array
    {
        return [
            'columns' => [
                ['label' => 'Player'], ['label' => 'Damage', 'numeric' => true], ['label' => 'DPS', 'numeric' => true], ['label' => 'Healing', 'numeric' => true], ['label' => 'HPS', 'numeric' => true],
                ['label' => 'Damage taken', 'numeric' => true], ['label' => 'Deaths', 'numeric' => true], ['label' => 'Interrupts', 'numeric' => true], ['label' => 'Dispels', 'numeric' => true],
            ],
            'rows' => array_map(fn (array $p): array => ['cells' => [
                ['text' => Format::characterName($p['name']), 'href' => FightRows::playerHref($p['name']), 'dot' => true, 'characterClass' => $p['class']],
                Format::number($p['figures']['damage']), FightRows::rate($p['figures']['damage'], $seconds),
                Format::number($p['figures']['healing']), FightRows::rate($p['figures']['healing'], $seconds),
                Format::number($p['figures']['taken']), Format::number($p['figures']['deaths']), Format::number($p['figures']['interrupts']), Format::number($p['figures']['dispels']),
            ]], $players),
        ];
    }

    /**
     * @param  list<array{npc: int, seen: int, died: int, damage: int}>  $creatures
     * @param  array<int, string>  $names
     * @return array{columns: list<array<string, mixed>>, rows: list<array<string, mixed>>}
     */
    private static function creatures(array $creatures, array $names): array
    {
        return [
            'columns' => [['label' => 'Creature'], ['label' => 'Seen', 'numeric' => true], ['label' => 'Died', 'numeric' => true], ['label' => 'Damage dealt', 'numeric' => true]],
            'rows' => array_map(fn (array $c): array => ['cells' => [
                ['text' => $names[$c['npc']] ?? 'Creature '.$c['npc'], 'href' => '/creatures/'.$c['npc']],
                Format::number($c['seen']), Format::number($c['died']), Format::number($c['damage']),
            ]], $creatures),
        ];
    }

    /**
     * What one player did: the fold-out under the players table.
     *
     * @param  array<string, mixed>  $player
     * @param  array{spell: array<int, string>, npc: array<int, string>}  $names
     * @return array<string, mixed>
     */
    private static function detail(array $player, array $names): array
    {
        /** @var list<array{seconds: float|null, hits: list<array{spell: int|string|null, amount: int, overkill: int, npc: int|null, player: string|null}>}> $deaths */
        $deaths = $player['deaths'];

        return [
            'name' => Format::characterName($player['name']),
            'class' => $player['class'],
            'summary' => Format::characterName($player['name']).': '.Format::number($player['figures']['damage']).' damage, '.Format::number($player['figures']['healing']).' healing',
            'damage' => self::spells($player['damage'], $names['spell']),
            'healing' => self::spells($player['healing'], $names['spell']),
            'deaths' => array_map(fn (array $death): array => self::death($death, $names), $deaths),
            'auras' => self::auras($player['auras'], $names['spell']),
        ];
    }

    /**
     * @param  list<array{spell: int, amount: int, count: int}>  $rows
     * @param  array<int, string>  $names
     * @return array{columns: list<array<string, mixed>>, rows: list<array<string, mixed>>}|null
     */
    private static function spells(array $rows, array $names): ?array
    {
        if ($rows === []) {
            return null;
        }

        return [
            'columns' => [['label' => 'Spell'], ['label' => 'Amount', 'numeric' => true], ['label' => 'Uses', 'numeric' => true]],
            'rows' => array_map(fn (array $row): array => ['cells' => [self::spell($row['spell'], $names), Format::number($row['amount']), Format::number($row['count'])]], $rows),
        ];
    }

    /**
     * @param  list<array{spell: int, buff: bool, seconds: float|null, applies: int}>  $auras
     * @param  array<int, string>  $names
     * @return array{columns: list<array<string, mixed>>, rows: list<array<string, mixed>>}|null
     */
    private static function auras(array $auras, array $names): ?array
    {
        if ($auras === []) {
            return null;
        }

        return [
            'columns' => [['label' => 'Aura'], ['label' => 'Kind'], ['label' => 'Uptime', 'numeric' => true], ['label' => 'Applied', 'numeric' => true]],
            'rows' => array_map(fn (array $aura): array => ['cells' => [
                self::spell($aura['spell'], $names), $aura['buff'] ? 'Buff' : 'Debuff', FightRows::length($aura['seconds']), Format::number($aura['applies']),
            ]], $auras),
        ];
    }

    /**
     * @param  array{seconds: float|null, hits: list<array{spell: int|string|null, amount: int, overkill: int, npc: int|null, player: string|null}>}  $death
     * @param  array{spell: array<int, string>, npc: array<int, string>}  $names
     * @return array{when: string, hits: array{columns: list<array<string, mixed>>, rows: list<array<string, mixed>>}}
     */
    private static function death(array $death, array $names): array
    {
        return [
            'when' => $death['seconds'] === null ? 'Died' : 'Died at '.Format::duration($death['seconds']),
            'hits' => [
                'columns' => [['label' => 'Last hits'], ['label' => 'From'], ['label' => 'Amount', 'numeric' => true], ['label' => 'Overkill', 'numeric' => true]],
                'rows' => array_map(fn (array $hit): array => ['cells' => [
                    is_int($hit['spell']) ? self::spell($hit['spell'], $names['spell']) : ($hit['spell'] ?? 'Unknown'),
                    $hit['player'] !== null ? ['text' => Format::characterName($hit['player']), 'href' => FightRows::playerHref($hit['player'])] : ($hit['npc'] !== null ? ['text' => $names['npc'][$hit['npc']] ?? 'Creature '.$hit['npc'], 'href' => '/creatures/'.$hit['npc']] : '–'),
                    Format::number($hit['amount']), $hit['overkill'] > 0 ? Format::number($hit['overkill']) : '–',
                ]], $death['hits']),
            ],
        ];
    }

    /**
     * @param  array<int, string>  $names
     * @return array{text: string, href?: string}
     */
    private static function spell(int $id, array $names): array
    {
        if ($id === 0) {
            return ['text' => 'Melee'];
        }

        return ['text' => $names[$id] ?? 'Spell '.$id, 'href' => '/spells/'.$id];
    }
}
