<?php

namespace App\Actions\Public\History;

use App\Actions\Battlenet\ListCatalogNames;
use App\Models\BnetCharacterSnapshot;
use App\Support\Battlenet\AchievementKind;
use App\Support\Battlenet\CatalogKind;
use App\Support\History\HistoryEvent;
use App\Support\History\HistoryScope;
use App\Support\History\HistorySource;

/**
 * What changed between two consecutive snapshots of a character, as moments known only to a window: after the login of
 * the earlier snapshot and by the login of the later (`from` and `at`). A level gained, a reputation standing that rose to
 * a higher tier and a profession whose skill passed 75, 150, 225 or 300. A level, or a skill threshold, that already has
 * an exact time from Scarlet or from an achievement of the character is not repeated. A reputation or profession the
 * catalog has no name for is left out, and so is a reputation the earlier snapshot does not list.
 *
 * @phpstan-import-type Event from HistoryEvent
 */
class ListSnapshotMoments
{
    public const array SKILL_STEPS = [75, 150, 225, 300];

    public function __construct(private readonly ListCatalogNames $catalog) {}

    /**
     * @param  list<BnetCharacterSnapshot>  $snapshots  oldest first
     * @param  array<int, true>  $levels  the levels with an exact time
     * @param  array<int, array<int, true>>  $skills  the skill thresholds with an exact time, by profession id
     * @return list<Event>
     */
    public function handle(array $snapshots, array $levels, array $skills): array
    {
        $names = $this->names($snapshots);
        $events = [];
        foreach (array_slice($snapshots, 1) as $index => $next) {
            $previous = $snapshots[$index];
            $window = [$previous->login_at->utc(), $next->login_at->utc()];
            $gained = $previous->level !== null && $next->level !== null && $next->level > $previous->level ? range($previous->level + 1, $next->level) : [];
            foreach ($gained as $level) {
                if (! isset($levels[$level])) {
                    $events[] = HistoryEvent::make($window[1], AchievementKind::Level, 'Reached level '.$level, $level, HistorySource::Snapshot, HistoryScope::Character, $window[0]);
                }
            }
            foreach ((array) ($next->figures['reps'] ?? []) as $faction => $standing) {
                $was = ((array) ($previous->figures['reps'] ?? []))[$faction][0] ?? null;
                if ($was !== null && $standing[0] > $was && isset($names[CatalogKind::Reputation->value][(int) $faction])) {
                    $events[] = HistoryEvent::make($window[1], AchievementKind::Reputation, $names[CatalogKind::Reputation->value][(int) $faction].' standing rose to tier '.$standing[0], $standing[0], HistorySource::Snapshot, HistoryScope::Character, $window[0]);
                }
            }
            foreach ((array) ($next->figures['skills'] ?? []) as $profession => $skill) {
                $was = (int) (((array) ($previous->figures['skills'] ?? []))[$profession] ?? 0);
                foreach (self::SKILL_STEPS as $step) {
                    if ($was < $step && $skill >= $step && ! isset($skills[(int) $profession][$step]) && isset($names[CatalogKind::Profession->value][(int) $profession])) {
                        $events[] = HistoryEvent::make($window[1], AchievementKind::Skill, $names[CatalogKind::Profession->value][(int) $profession].' skill reached '.$step, $step, HistorySource::Snapshot, HistoryScope::Character, $window[0]);
                    }
                }
            }
        }

        return $events;
    }

    /**
     * @param  list<BnetCharacterSnapshot>  $snapshots
     * @return array<string, array<int, string>>
     */
    private function names(array $snapshots): array
    {
        $reps = $skills = [];
        foreach ($snapshots as $snapshot) {
            $reps = [...$reps, ...array_keys((array) ($snapshot->figures['reps'] ?? []))];
            $skills = [...$skills, ...array_keys((array) ($snapshot->figures['skills'] ?? []))];
        }

        return $this->catalog->handle([
            CatalogKind::Reputation->value => array_map(intval(...), $reps),
            CatalogKind::Profession->value => array_map(intval(...), $skills),
        ]);
    }
}
