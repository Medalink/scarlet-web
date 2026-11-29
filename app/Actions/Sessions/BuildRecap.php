<?php

namespace App\Actions\Sessions;

use App\Actions\Rollups\RebuildSessionRates;
use App\Models\Character;
use App\Support\Recap\Counters;
use App\Support\Recap\History;
use App\Support\Recap\Peers;
use App\Support\Recap\Route;
use App\Support\Recap\Runs;
use App\Support\Recap\Scope;
use App\Support\Recap\Stretches;
use App\Support\Recap\Timeline;
use App\Support\Recap\Top;
use App\Support\SessionTitle;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * The SessionRecap of one run of one character (CONTRACTS.md, "Session recap"; a run is the pieces that Runs joins), built from its session rows added up and the fact tables the way
 * the app's recap.rs builds it from the log. `buckets.combat` is zero until the decoder keeps fight times with a time, `feats` comes from `feat_events` (ShowSessionFeats), `compare` is null while the bracket
 * has fewer than 20 sessions, and `links` is left to ShowSession. `$economy` false leaves out what a public page may not show without the owner's say.
 */
class BuildRecap
{
    private const array ECONOMY_COUNTERS = ['earned', 'spent', 'sold', 'repairs'];

    public function __construct(private readonly ShowSessionFeats $feats) {}

    /** @return array<string, mixed>|null null when the character has no piece that starts at `$start`; a piece inside a run gives its run, whose `start` is the run's first piece */
    public function handle(Character $character, int $start, bool $economy): ?array
    {
        $starts = Runs::holding($character->id, $start);
        if ($starts === null) {
            return null;
        }
        $scope = new Scope($character->id, $starts);
        $first = DB::table('sessions')->where('character_id', $character->id)->where('session_start', $scope->start)->first(['class', 'ruleset_id', 'level_start']);
        $session = $this->totals($scope);
        $start = $scope->start;
        $counters = Counters::read($scope, $session);
        $played = intdiv((int) $session->played_ms, 1000);
        $end = (int) strtotime((string) $session->end_at);
        $level = [(int) $first?->level_start, max((int) $first?->level_start, (int) $session->level_end)];
        $stretches = Stretches::read($scope);
        $miles = (($counters['foot'] ?? 0) + ($counters['walk'] ?? 0) + ($counters['mount'] ?? 0) + ($counters['fly'] ?? 0) + ($counters['swim'] ?? 0)) / 1760;
        $history = History::read($scope, History::totals([
            'played' => $played,
            'xp' => $counters['xp'] ?? 0,
            'kills' => $counters['kills'] ?? 0,
            'quests' => $counters['quests'] ?? 0,
            'earned' => $counters['earned'] ?? 0,
            'distance' => (int) round((float) $session->distance),
            'deaths' => $counters['deaths'] ?? 0,
        ], $miles * 1760));
        $levels = Timeline::levels($scope);

        $recap = [
            'v' => 1,
            'character' => $character->name,
            'class' => (string) $first?->class,
            'start' => $start,
            'end' => $end,
            'played' => $played,
            'level' => $level,
            'zone' => $stretches['zone'],
            'title' => SessionTitle::make($level, $stretches['zone'], $stretches['dungeon'], $counters['quests'] ?? 0, $counters['kills'] ?? 0, Counters::gathered($scope), $miles, count(array_unique(array_column($stretches['zones'], 'name'))), $played),
            'xp' => Counters::xp($scope),
            'runs' => Counters::dungeons($scope),
            'counters' => $counters,
            'buckets' => Timeline::buckets($scope, max(0, $end - $start) * 1000),
            'zones' => $stretches['zones'],
            'levels' => $levels,
            'moments' => Timeline::moments($scope),
            'route' => Route::read($scope),
            'feats' => $this->feats->handle($scope, $played, $economy),
            'bests' => $history['bests'],
            'own' => $history['own'],
            'top' => Top::read($scope),
            'compare' => $this->compare($first, $counters, $played),
        ];

        return $economy ? $recap : $this->withoutEconomy($recap);
    }

    /** The figures of every piece of the run added up, the highest level reached, and the latest end. */
    private function totals(Scope $scope): stdClass
    {
        return $scope->rows('sessions')->selectRaw(
            'sum(played_ms) as played_ms, sum(kills) as kills, sum(deaths) as deaths, sum(quests_done) as quests_done, sum(xp_total) as xp_total, sum(copper_earned) as copper_earned, '
            .'sum(copper_spent) as copper_spent, sum(distance) as distance, max(level_end) as level_end, '
            .'max(coalesce(end_at, to_timestamp(session_start + played_ms / 1000.0))) as end_at'
        )->first() ?? new stdClass;
    }

    /**
     * @param  array<string, int>  $counters
     * @return array<string, mixed>|null null for a run under ten minutes, which the bands leave out, and when its bracket has no band
     */
    private function compare(?stdClass $session, array $counters, int $played): ?array
    {
        if ($session === null || $played * 1000 < RebuildSessionRates::MIN_PLAYED_MS || $session->level_start === null) {
            return null;
        }
        $hours = $played / 3600;

        return Peers::read((int) $session->ruleset_id, (int) $session->level_start, [
            'xp_h' => ($counters['xp'] ?? 0) / $hours,
            'kills_h' => ($counters['kills'] ?? 0) / $hours,
            'quests_h' => ($counters['quests'] ?? 0) / $hours,
        ]);
    }

    /**
     * @param  array<string, mixed>  $recap
     * @return array<string, mixed>
     */
    private function withoutEconomy(array $recap): array
    {
        $recap['counters'] = array_diff_key($recap['counters'], array_flip(self::ECONOMY_COUNTERS));
        $recap['bests'] = array_values(array_diff($recap['bests'], ['earned']));

        return $recap;
    }
}
