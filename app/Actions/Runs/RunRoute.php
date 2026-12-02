<?php

namespace App\Actions\Runs;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** The subzones a run walked through, in the order it first entered them. */
class RunRoute
{
    /**
     * The `subzones` of the run's pieces (docs/ROWS.md, `dungeon_runs`), each name once. Empty for a run stored before decoder version 31.
     *
     * @param  array{at: CarbonImmutable, end_at: CarbonImmutable, character_id: int, instance_id: int, ruleset_id: int}  $run
     * @return list<string>
     */
    public function handle(array $run): array
    {
        $pieces = DB::table('dungeon_runs')
            ->where('character_id', $run['character_id'])->where('instance_id', $run['instance_id'])->where('ruleset_id', $run['ruleset_id'])->where('counted', true)
            ->whereNotNull('subzones')
            ->whereBetween('at', [$run['at'], $run['end_at']])
            ->orderBy('at')->orderBy('run_index')
            ->pluck('subzones');
        $route = [];
        foreach ($pieces as $piece) {
            $names = json_decode((string) $piece, true);
            foreach (is_array($names) ? $names : [] as $name) {
                if (is_string($name) && $name !== '' && ! in_array($name, $route, true)) {
                    $route[] = $name;
                }
            }
        }

        return $route;
    }
}
