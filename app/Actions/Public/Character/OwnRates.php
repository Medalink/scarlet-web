<?php

namespace App\Actions\Public\Character;

use App\Actions\Rollups\RebuildCharacterRates as Rates;
use App\Support\MovementMode;
use Illuminate\Support\Facades\DB;

/** A character's own kills, XP, deaths, quests, miles and jumps an hour over its counted sessions in one ten-level bracket of one ruleset. */
class OwnRates
{
    /** @return array<string, float> by metric; empty when the character played under {@see Rates::MIN_PLAYED_MS} there */
    public function handle(int $characterId, int $rulesetId, int $bracket): array
    {
        $sessions = DB::table('sessions')->where('character_id', $characterId)->where('counted', true)->where('ruleset_id', $rulesetId)->whereBetween('level_start', [$bracket, $bracket + 9]);
        $total = (clone $sessions)->selectRaw('coalesce(sum(played_ms), 0) as played, coalesce(sum(kills), 0) as kills, coalesce(sum(xp_total), 0) as xp, coalesce(sum(deaths), 0) as deaths, coalesce(sum(quests_done), 0) as quests')->first();
        if ($total === null || (int) $total->played < Rates::MIN_PLAYED_MS) {
            return [];
        }
        $hours = (int) $total->played / 3_600_000;
        $moved = DB::table('movement_stretches')->where('character_id', $characterId)->where('counted', true)
            ->whereIn('session_start', (clone $sessions)->select('session_start'))
            ->selectRaw('coalesce(sum(case when mode in (?, ?, ?, ?) then yards else 0 end), 0) as yards, coalesce(sum(jumps), 0) as jumps', [MovementMode::Run->value, MovementMode::Walk->value, MovementMode::Mount->value, MovementMode::Swim->value])->first();

        return [
            Rates::KILLS => (int) $total->kills / $hours,
            Rates::XP => (int) $total->xp / $hours,
            Rates::DEATHS => (int) $total->deaths / $hours,
            Rates::QUESTS => (int) $total->quests / $hours,
            Rates::MILES => (int) ($moved->yards ?? 0) / 1760 / $hours,
            Rates::JUMPS => (int) ($moved->jumps ?? 0) / $hours,
        ];
    }
}
