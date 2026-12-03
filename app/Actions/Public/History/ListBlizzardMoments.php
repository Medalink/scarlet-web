<?php

namespace App\Actions\Public\History;

use App\Models\BnetAchievement;
use App\Support\Battlenet\AchievementKind;
use App\Support\History\HistoryEvent;
use App\Support\History\HistoryScope;
use App\Support\History\HistorySource;
use App\Support\History\HistorySubject;
use Illuminate\Support\Carbon;

/**
 * Merges the dated achievements of a character's stored Blizzard section into the moments Scarlet recorded. Each
 * achievement whose meaning is stored is attributed by `AttributeAchievement`. A level achievement of the character that
 * Scarlet saw the level-up for adds no moment of its own: Scarlet's moment stays, naming the achievement when its time
 * agrees. An achievement whose meaning is not stored yet is left out.
 *
 * @phpstan-import-type Event from HistoryEvent
 * @phpstan-import-type Sibling from ListSiblings
 */
class ListBlizzardMoments
{
    public function __construct(private readonly AttributeAchievement $attribute) {}

    /**
     * @param  list<array{int, int}>  $done  `[achievement id, unix milliseconds]` of the stored achievements section
     * @param  list<Sibling>|null  $siblings
     * @param  list<Event>  $scarlet  the moments Scarlet recorded
     * @return array{events: list<Event>, levels: array<int, true>, skills: array<int, array<int, true>>} the merged moments, the levels that have an exact time from either source, and the skill thresholds an achievement of the character dates, by profession id
     */
    public function handle(array $done, HistorySubject $subject, ?array $siblings, array $scarlet): array
    {
        $meanings = BnetAchievement::query()->whereIn('id', array_column($done, 0))->get()->keyBy('id');
        $levels = array_fill_keys(array_keys($subject->levelTimes), true);
        $skills = [];
        $agreed = [];
        $blizzard = [];
        foreach ($done as [$id, $ms]) {
            $meaning = $meanings->get($id);
            if ($meaning === null) {
                continue;
            }
            $at = Carbon::createFromTimestampMsUTC($ms);
            $attribution = $this->attribute->handle($meaning, $at, $subject, $siblings);
            $level = $meaning->kind === AchievementKind::Level && $attribution->scope === HistoryScope::Character ? $meaning->amount : null;
            if ($level !== null && isset($subject->levelTimes[$level])) {
                $agreed[$level] = $attribution->agrees ? $meaning->name : null;

                continue;
            }
            if ($level !== null) {
                $levels[$level] = true;
            }
            if ($meaning->kind === AchievementKind::Skill && $attribution->scope === HistoryScope::Character && $meaning->amount !== null) {
                $skills[(int) $meaning->subject][$meaning->amount] = true;
            }
            $blizzard[] = HistoryEvent::make($at, $meaning->kind, $level === null ? $meaning->name : 'Reached level '.$level, $meaning->amount, HistorySource::Blizzard, $attribution->scope);
        }
        $named = array_map(fn (array $event): array => $event['kind'] === AchievementKind::Level && $event['value'] !== null && isset($agreed[$event['value']]) ? [...$event, 'agrees' => $agreed[$event['value']]] : $event, $scarlet);

        return ['events' => [...$named, ...$blizzard], 'levels' => $levels, 'skills' => $skills];
    }
}
