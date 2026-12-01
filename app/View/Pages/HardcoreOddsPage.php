<?php

namespace App\View\Pages;

use App\Support\KillerKind;
use App\Support\PlayerClass;
use App\View\Format;

/** The "Will I make 60?" block of docs/DESIGN.md (Hardcore memorial) from the answers of HardcoreOdds and HardcoreKillers. */
final class HardcoreOddsPage
{
    public const string NO_KILLERS = 'No deaths recorded at these levels.';

    /**
     * @param  array{odds: float|null, reached: int, reason: string|null}  $odds
     * @param  array{from: int, to: int, rows: list<array{kind: string, killer: string, npc_id: int|null, deaths: int, characters: int}>}  $killers
     * @return array{level: int, percent: string|null, reached: string, reason: string|null, killersTitle: string, killers: list<array<string, mixed>>}
     */
    public static function data(?PlayerClass $class, int $level, array $odds, array $killers): array
    {
        $top = max([1, ...array_column($killers['rows'], 'deaths')]);

        return [
            'level' => $level,
            'percent' => $odds['odds'] === null ? null : Format::number($odds['odds'] * 100, 1).'%',
            'reached' => Format::count($odds['reached'], 'character').' that reached level '.$level,
            'reason' => $odds['reason'],
            'killersTitle' => 'What killed '.($class === null ? 'hardcore characters' : Format::className($class->value).' hardcore characters').' at '.($killers['from'] === $killers['to'] ? 'level '.$killers['from'] : 'levels '.$killers['from'].' to '.$killers['to']),
            'killers' => array_map(fn (array $row): array => [
                'label' => $row['killer'],
                'value' => Format::count($row['deaths'], 'death'),
                'share' => $row['deaths'] / $top * 100,
                'href' => $row['npc_id'] === null || $row['kind'] !== KillerKind::Creature->value ? null : '/creatures/'.$row['npc_id'],
            ], $killers['rows']),
        ];
    }
}
