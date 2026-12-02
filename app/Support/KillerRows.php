<?php

namespace App\Support;

use App\Actions\Public\ResolvePlayerName;

/**
 * Killer rows of the public aggregates. Rows imported from before the decoder wrote a killer kind have none, so a name
 * that looks like a player's is a player whatever its kind says, and a kind-less creature is a creature. A player is
 * one row by the name the game gave, or the name behind its pseudonym; rows of one name merge.
 */
final class KillerRows
{
    /**
     * @param  list<array<string, mixed>>  $rows  kind, killer, deaths, characters, npc_id
     * @return list<array<string, mixed>>
     */
    public static function shown(array $rows, ResolvePlayerName $players): array
    {
        $names = $players->handle(array_map(fn (array $row): string => (string) $row['killer'], $rows));
        $merged = [];
        foreach ($rows as $row) {
            $player = $row['kind'] === KillerKind::Player->value || PlayerNameShape::matches((string) $row['killer']);
            $kind = $player ? KillerKind::Player->value : ($row['kind'] ?? KillerKind::Creature->value);
            $killer = $player ? PlayerNameShape::display((string) $row['killer'], $names) : (string) $row['killer'];
            $key = $kind.'|'.$killer;
            $merged[$key] ??= [...$row, 'kind' => $kind, 'killer' => $killer, 'npc_id' => $player ? null : $row['npc_id'], 'deaths' => 0, 'characters' => 0];
            $merged[$key]['deaths'] += (int) $row['deaths'];
            $merged[$key]['characters'] = max($merged[$key]['characters'], (int) $row['characters']);
        }
        $rows = array_values($merged);
        usort($rows, fn (array $a, array $b): int => ($b['deaths'] <=> $a['deaths']) ?: strcmp($a['killer'], $b['killer']));

        return $rows;
    }
}
