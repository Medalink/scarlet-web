<?php

namespace App\Actions\Account;

use App\Models\Character;
use Illuminate\Support\Facades\DB;

/**
 * What one of an account's characters shares with a named player (`/account/together`, DESIGN.md Pages): the sessions that list the player in
 * `group_mates`, the seconds the rows add up to and the deaths of the character in those sessions. `group_mates` holds no spans of time, so a
 * death counts for the whole session. The caller has checked that `$own` is a character of the signed-in account; no other character is ever read.
 */
class TimeTogether
{
    /** @return array{sessions: int, seconds: int, deaths: int} */
    public function handle(Character $own, string $who): array
    {
        $rows = DB::table('group_mates')->where('character_id', $own->id)->where('counted', true)
            ->whereRaw('lower(who) = ?', [Character::keyFor($who)])->get(['session_start', 'seconds']);
        $starts = $rows->pluck('session_start')->unique()->values()->all();
        $deaths = $starts === [] ? 0 : DB::table('deaths')->where('character_id', $own->id)->where('counted', true)->whereIn('session_start', $starts)->count();

        return ['sessions' => count($starts), 'seconds' => (int) $rows->sum('seconds'), 'deaths' => $deaths];
    }
}
