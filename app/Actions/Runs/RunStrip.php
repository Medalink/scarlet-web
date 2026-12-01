<?php

namespace App\Actions\Runs;

use App\Support\MergedRuns;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Where a run stands among the runs of its instance and ruleset at its level: the clear time and the deaths against the server. */
class RunStrip
{
    public const int BRACKET = 5;

    public const string TOO_FEW = 'Too few characters have run this at this level to compare';

    public const string NO_LEVEL = 'The level at entry was not recorded';

    /**
     * The runs compared are the counted merged runs of the same instance and ruleset that killed at least as many bosses, with a level at
     * entry in the same bracket of {@see self::BRACKET} levels, the run itself left out. `faster` is the share of them that took strictly
     * longer, `fewerDeaths` the share with strictly more deaths, each rounded down. Both are null, with the reason, when under
     * `scarlet.min_characters` characters ran them.
     *
     * @param  array{at: CarbonImmutable, character_id: int, instance_id: int, ruleset_id: int, level: int|null, seconds: float, bosses: int, deaths: int}  $run
     * @return array{bracket: string|null, runs: int, faster: int|null, fewerDeaths: int|null, reason: string|null}
     */
    public function handle(array $run): array
    {
        if ($run['level'] === null) {
            return ['bracket' => null, 'runs' => 0, 'faster' => null, 'fewerDeaths' => null, 'reason' => self::NO_LEVEL];
        }
        $low = intdiv($run['level'], self::BRACKET) * self::BRACKET;
        $bracket = $low.'-'.($low + self::BRACKET - 1);
        $compared = DB::query()->fromSub(MergedRuns::query($run['ruleset_id'], $run['instance_id'], span: true), 'm')
            ->whereBetween('level', [$low, $low + self::BRACKET - 1])
            ->where('bosses', '>=', $run['bosses'])
            ->whereRaw('not (character_id = ? and at = ?)', [$run['character_id'], $run['at']])
            // A filtered count has no query-builder form: one scan answers both shares.
            ->selectRaw('count(*) as runs, count(distinct character_id) as characters, count(*) filter (where inside > ?) as slower, count(*) filter (where deaths > ?) as more_deaths', [$run['seconds'], $run['deaths']])
            ->first();
        $runs = (int) ($compared->runs ?? 0);
        if ($compared === null || $runs === 0 || (int) $compared->characters < (int) config('scarlet.min_characters')) {
            return ['bracket' => $bracket, 'runs' => $runs, 'faster' => null, 'fewerDeaths' => null, 'reason' => self::TOO_FEW];
        }

        return [
            'bracket' => $bracket,
            'runs' => $runs,
            'faster' => intdiv(100 * (int) $compared->slower, $runs),
            'fewerDeaths' => intdiv(100 * (int) $compared->more_deaths, $runs),
            'reason' => null,
        ];
    }
}
