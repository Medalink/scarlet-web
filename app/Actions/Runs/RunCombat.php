<?php

namespace App\Actions\Runs;

use App\Support\ClassRows\Meter;
use App\Support\ClassRows\MeterPlace;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** What the client's damage meter reported for the fights of a run. */
class RunCombat
{
    /** The meters a run shows, in the order shown. */
    public const array METERS = [Meter::Damage, Meter::Healing, Meter::Interrupts, Meter::Dispels, Meter::Avoidable];

    /**
     * The `meter_totals` rows of the character's dungeon and raid fights whose first report falls between the run's entry and its last
     * leave, summed per meter. A row is one session's fights at one level, so a session that ran several dungeons counts for the run of its
     * first report. A meter with no row is left out; `fight_ms` is the fights' seconds in milliseconds.
     *
     * @param  array{at: CarbonImmutable, end_at: CarbonImmutable, character_id: int}  $run
     * @return list<array{meter: string, total: int, best: int, fights: int, fight_ms: int}>
     */
    public function handle(array $run): array
    {
        $rows = DB::table('meter_totals')
            ->where('character_id', $run['character_id'])->where('counted', true)
            ->whereIn('place', [MeterPlace::Dungeon->value, MeterPlace::Raid->value])
            ->whereIn('meter', array_map(fn (Meter $meter): string => $meter->value, self::METERS))
            ->whereBetween('at', [$run['at'], $run['end_at']])
            ->groupBy('meter')
            ->selectRaw('meter, sum(total) as total, max(best) as best, sum(fights) as fights, sum(fight_ms) as fight_ms')
            ->get()
            ->keyBy('meter');
        $out = [];
        foreach (self::METERS as $meter) {
            $row = $rows->get($meter->value);
            if ($row !== null) {
                $out[] = ['meter' => $meter->value, 'total' => (int) $row->total, 'best' => (int) $row->best, 'fights' => (int) $row->fights, 'fight_ms' => (int) $row->fight_ms];
            }
        }

        return $out;
    }
}
