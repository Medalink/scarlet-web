<?php

namespace App\Actions\Runs;

use App\Support\MergedRuns;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** The one merged run of a character that began at a second: its instance, ruleset, time inside, bosses, deaths, wipes, wing, level at entry, span and run token. */
class FindRun
{
    /**
     * Null when the character has no counted run beginning at `$at` (epoch seconds).
     *
     * @return array{at: CarbonImmutable, end_at: CarbonImmutable, character_id: int, instance_id: int, ruleset_id: int, name: string|null, level: int|null, seconds: float, bosses: int, deaths: int, run_token: string|null, wing: string|null, wipes: int|null}|null
     */
    public function handle(int $characterId, int $at): ?array
    {
        $start = CarbonImmutable::createFromTimestampUTC($at);
        $piece = DB::table('dungeon_runs')->where('character_id', $characterId)->where('counted', true)->where('at', $start)
            ->orderBy('run_index')->first(['ruleset_id', 'instance_id']);
        if ($piece === null) {
            return null;
        }
        $run = MergedRuns::query((int) $piece->ruleset_id, (int) $piece->instance_id, character: $characterId, span: true)
            ->havingRaw('min(at) = ?', [$start])
            ->first();
        if ($run === null) {
            return null;
        }

        return [
            'at' => $start,
            'end_at' => CarbonImmutable::parse((string) $run->end_at, 'UTC'),
            'character_id' => $characterId,
            'instance_id' => (int) $piece->instance_id,
            'ruleset_id' => (int) $piece->ruleset_id,
            'name' => $run->name === null ? null : (string) $run->name,
            'level' => $run->level === null ? null : (int) $run->level,
            'seconds' => (float) $run->inside,
            'bosses' => (int) $run->bosses,
            'deaths' => (int) $run->deaths,
            'run_token' => $run->run_token === null ? null : (string) $run->run_token,
            'wing' => $run->wing === null ? null : (string) $run->wing,
            'wipes' => $run->wipes === null ? null : (int) $run->wipes,
        ];
    }
}
