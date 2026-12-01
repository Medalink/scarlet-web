<?php

namespace App\Actions\Ingest;

use App\Support\FactSpans;
use App\Support\FactTable;
use Illuminate\Support\Facades\DB;

/**
 * Sets `sessions.distance` from the placed path points of the sessions it is given: the summed length of the steps
 * between consecutive points, in world widths (the world is 3:2, so a step down counts two thirds). A step longer
 * than `MAX_STEP` is a teleport or a loading screen, not walking, and is left out.
 * A session with no step that counts is measured as 0,
 * so `maps:place-points` does not come back to it.
 */
class MeasureDistance
{
    /** The longest step that counts, in world widths (about 50 world units). */
    public const float MAX_STEP = 0.05;

    /**
     * Measure one session. `$spans` are where its fact rows are, when the caller knows them: the read then looks at
     * the chunks of the `path_points` span and no others.
     */
    public function handle(int $characterId, int $sessionStart, ?FactSpans $spans = null): void
    {
        $points = DB::table('path_points')->where('character_id', $characterId)->where('session_start', $sessionStart)->whereNotNull('u');
        $steps = ($spans ?? FactSpans::unknown())->bound($points, FactTable::PathPoints)
            ->selectRaw('sqrt(power(u - lag(u) over (order by at), 2) + power((v - lag(v) over (order by at)) * (2.0 / 3.0), 2)) as step');
        $total = DB::query()->fromSub($steps, 'steps')->where('step', '<=', self::MAX_STEP)->selectRaw('coalesce(sum(step), 0)');

        DB::table('sessions')->where('character_id', $characterId)->where('session_start', $sessionStart)->update(['distance' => $total]);
    }
}
