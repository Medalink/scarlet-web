<?php

namespace App\Support;

/**
 * Which runs of other characters are the same run as one run, and what a group of such runs shows together (docs/DESIGN.md,
 * Dungeon run pages). It reads only the rows it is given and never chains through a third run.
 *
 * A run is `{character_id, at, instance_id, token, kills}` with `at` in epoch seconds, `token` the addon's run token or null
 * and `kills` the boss kills of the run as `{key, name, encounter_id, at}`, `key` the encounter id or the lower-case name.
 */
final class SharedRun
{
    /** Two runs of one dungeon that began further apart than this are not the same run. */
    public const int ENTRY_SECONDS = 1800;

    /** A boss both runs killed this close together was one kill. */
    public const int KILL_SECONDS = 15;

    /** Rolls of one item this close together are one roll seen by more than one upload. */
    public const int ROLL_SECONDS = 60;

    /**
     * The character ids of the candidates that are the same run as `$run`. Runs that both carry a token are the same run when the
     * tokens are equal and not otherwise. Without two tokens they are the same run when they began within `ENTRY_SECONDS` and
     * one boss was killed in both within `KILL_SECONDS`.
     *
     * @param  array{character_id: int, at: int, instance_id: int, token: string|null, kills: list<array{key: string, name: string, encounter_id: int|null, at: int}>}  $run
     * @param  list<array{character_id: int, at: int, instance_id: int, token: string|null, kills: list<array{key: string, name: string, encounter_id: int|null, at: int}>}>  $candidates
     * @return list<int>
     */
    public static function members(array $run, array $candidates): array
    {
        $ids = [];
        foreach ($candidates as $other) {
            if ($other['character_id'] !== $run['character_id'] && self::same($run, $other)) {
                $ids[] = $other['character_id'];
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * Each boss any of the runs killed, at its earliest kill among them, as seconds after `$origin`, earliest first.
     *
     * @param  list<list<array{key: string, name: string, encounter_id: int|null, at: int}>>  $kills  one list for each run
     * @return list<array{key: string, name: string, encounter_id: int|null, seconds: int}>
     */
    public static function bosses(array $kills, int $origin): array
    {
        $first = [];
        foreach ($kills as $run) {
            foreach ($run as $kill) {
                if (! isset($first[$kill['key']]) || $kill['at'] < $first[$kill['key']]['at']) {
                    $first[$kill['key']] = $kill;
                }
            }
        }
        uasort($first, fn (array $a, array $b): int => $a['at'] <=> $b['at']);

        return array_values(array_map(fn (array $kill): array => ['key' => $kill['key'], 'name' => $kill['name'], 'encounter_id' => $kill['encounter_id'], 'seconds' => $kill['at'] - $origin], $first));
    }

    /**
     * One row for each roll that more than one upload saw: rolls of one item within `ROLL_SECONDS` are one when their winners are
     * the same or one of them has no name, and the one with a name is kept.
     *
     * @param  list<array{item_id: int, at: int, winner: string|null, type: string|null, roll: int|null}>  $rolls
     * @return list<array{item_id: int, at: int, winner: string|null, type: string|null, roll: int|null}>
     */
    public static function rolls(array $rolls): array
    {
        usort($rolls, fn (array $a, array $b): int => $a['at'] <=> $b['at']);
        $kept = [];
        foreach ($rolls as $roll) {
            $seen = null;
            foreach ($kept as $at => $other) {
                if ($other['item_id'] === $roll['item_id'] && abs($other['at'] - $roll['at']) <= self::ROLL_SECONDS && ($other['winner'] === null || $roll['winner'] === null || $other['winner'] === $roll['winner'])) {
                    $seen = $at;
                    break;
                }
            }
            if ($seen === null) {
                $kept[] = $roll;
            }
            if ($seen !== null && $kept[$seen]['winner'] === null) {
                $kept[$seen] = $roll;
            }
        }

        return $kept;
    }

    /**
     * @param  array{at: int, instance_id: int, token: string|null, kills: list<array{key: string, at: int}>}  $run
     * @param  array{at: int, instance_id: int, token: string|null, kills: list<array{key: string, at: int}>}  $other
     */
    private static function same(array $run, array $other): bool
    {
        if ($run['instance_id'] !== $other['instance_id']) {
            return false;
        }
        if ($run['token'] !== null && $other['token'] !== null) {
            return $run['token'] === $other['token'];
        }
        if (abs($run['at'] - $other['at']) > self::ENTRY_SECONDS) {
            return false;
        }
        foreach ($run['kills'] as $kill) {
            foreach ($other['kills'] as $theirs) {
                if ($kill['key'] === $theirs['key'] && abs($kill['at'] - $theirs['at']) <= self::KILL_SECONDS) {
                    return true;
                }
            }
        }

        return false;
    }
}
