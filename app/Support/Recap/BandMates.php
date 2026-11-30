<?php

namespace App\Support\Recap;

use App\Models\Character;
use Illuminate\Support\Facades\DB;

/**
 * The `With` row of the bands of a page (Session bands in DESIGN.md): the other players of each run from `group_mates`, read in one query for all the pieces of the page.
 * A player in several pieces of a run is one name with the seconds added and a flag true if true in any piece; the account's own characters are left out.
 * Friends and guild mates come first, then the most seconds grouped, then the name; the first `SHOWN` are kept and the rest counted. The rows exist only while the character shares `social`.
 */
final class BandMates
{
    public const int SHOWN = 5;

    /**
     * @param  list<array{start: int, pieces: non-empty-list<array{character: int, start: int, end: int, played_ms: int}>}>  $runs
     * @param  list<string>  $own  the names of the account's characters
     * @return array<int, array{top: list<array{name: string, class: string|null, friend: bool, guild: bool, secs: int}>, more: int}> by run start; a run with no other player is missing
     */
    public static function read(array $runs, array $own): array
    {
        $pieces = array_merge(...array_column($runs, 'pieces'));
        if ($pieces === []) {
            return [];
        }
        $runOf = [];
        foreach ($runs as $run) {
            foreach ($run['pieces'] as $piece) {
                $runOf[$piece['character'].'|'.$piece['start']] = $run['start'];
            }
        }
        $rows = DB::table('group_mates')->where('counted', true)
            ->whereIn('character_id', array_unique(array_column($pieces, 'character')))->whereIn('session_start', array_unique(array_column($pieces, 'start')))
            ->get(['character_id', 'session_start', 'who', 'class_file', 'friend', 'guild_mate', 'seconds']);

        $left = array_flip(array_map(Character::keyFor(...), $own));
        $merged = [];
        foreach ($rows as $row) {
            $run = $runOf[$row->character_id.'|'.$row->session_start] ?? null;
            $key = Character::keyFor((string) $row->who);
            if ($run === null || isset($left[$key])) {
                continue;
            }
            $mate = $merged[$run][$key] ?? ['name' => (string) $row->who, 'class' => null, 'friend' => false, 'guild' => false, 'secs' => 0];
            $mate['class'] = $row->class_file === null || $row->class_file === '' ? $mate['class'] : (string) $row->class_file;
            $mate['friend'] = $mate['friend'] || (bool) $row->friend;
            $mate['guild'] = $mate['guild'] || (bool) $row->guild_mate;
            $mate['secs'] += (int) $row->seconds;
            $merged[$run][$key] = $mate;
        }

        return array_map(self::cut(...), $merged);
    }

    /**
     * @param  array<string, array{name: string, class: string|null, friend: bool, guild: bool, secs: int}>  $mates
     * @return array{top: list<array{name: string, class: string|null, friend: bool, guild: bool, secs: int}>, more: int}
     */
    private static function cut(array $mates): array
    {
        $all = array_values($mates);
        usort($all, fn (array $a, array $b): int => [$b['friend'] || $b['guild'], $b['secs'], $a['name']] <=> [$a['friend'] || $a['guild'], $a['secs'], $b['name']]);

        return ['top' => array_slice($all, 0, self::SHOWN), 'more' => max(0, count($all) - self::SHOWN)];
    }
}
