<?php

namespace App\Support;

/** The boss places a floor carries from the game's encounter journal. */
final class DungeonJournalPins
{
    /**
     * By boss name, the first floor that places it (docs/DESIGN.md, Bosses on plans).
     *
     * @param  list<array{bosses: list<array{name: string, x: float, y: float}>}>  $floors
     * @return array<string, array{floor: int, x: float, y: float}>
     */
    public static function of(array $floors): array
    {
        $pins = [];
        foreach ($floors as $n => $floor) {
            foreach ($floor['bosses'] as $boss) {
                $pins[$boss['name']] ??= ['floor' => $n, 'x' => $boss['x'], 'y' => $boss['y']];
            }
        }

        return $pins;
    }
}
