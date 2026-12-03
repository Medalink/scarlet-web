<?php

namespace App\Actions\Public\History;

use App\Models\BnetAchievement;
use App\Support\Battlenet\AchievementKind;
use App\Support\History\Attribution;
use App\Support\History\HistoryScope;
use App\Support\History\HistorySubject;
use Illuminate\Support\Carbon;

/**
 * The one place that decides whose an achievement is (docs/DESIGN.md, History, Whose an achievement is). An achievement
 * of one character is that character's. An account-wide one is the character's only when it is provable: a level or
 * skill achievement the character's own class or profession and figure reach, and either Scarlet saw the character reach
 * that level within `AGREE_SECONDS` of the achievement, or the name is claimed and no other character of the claiming
 * Battle.net account could have earned it. Any other account-wide achievement belongs to the account.
 *
 * @phpstan-import-type Sibling from ListSiblings
 */
class AttributeAchievement
{
    public const int AGREE_SECONDS = 600;

    /**
     * @param  list<Sibling>|null  $siblings  the account's other characters, null when the name is not claimed
     */
    public function handle(BnetAchievement $achievement, Carbon $at, HistorySubject $subject, ?array $siblings): Attribution
    {
        if (! $achievement->account_wide) {
            return new Attribution(HistoryScope::Character, false);
        }
        $account = new Attribution(HistoryScope::Account, false);
        if ($achievement->amount === null) {
            return $account;
        }

        return match ($achievement->kind) {
            AchievementKind::Level => $this->level($achievement, $achievement->amount, $at, $subject, $siblings),
            AchievementKind::Skill => $this->skill($achievement, $achievement->amount, $subject, $siblings),
            default => $account,
        };
    }

    /** @param  list<Sibling>|null  $siblings */
    private function level(BnetAchievement $achievement, int $level, Carbon $at, HistorySubject $subject, ?array $siblings): Attribution
    {
        if ($subject->class?->value !== $achievement->subject || $subject->level === null || $subject->level < $level) {
            return new Attribution(HistoryScope::Account, false);
        }
        $seen = $subject->levelTimes[$level] ?? null;
        if ($seen !== null && abs($seen->getTimestamp() - $at->getTimestamp()) <= self::AGREE_SECONDS) {
            return new Attribution(HistoryScope::Character, true);
        }
        $rivals = array_filter($siblings ?? [], fn (array $sibling): bool => ($sibling['class'] === null || $sibling['class']->value === $achievement->subject) && ($sibling['level'] ?? PHP_INT_MAX) >= $level);

        return new Attribution($siblings !== null && $rivals === [] ? HistoryScope::Character : HistoryScope::Account, false);
    }

    /** @param  list<Sibling>|null  $siblings */
    private function skill(BnetAchievement $achievement, int $skill, HistorySubject $subject, ?array $siblings): Attribution
    {
        $profession = (int) $achievement->subject;
        if (($subject->skills[$profession] ?? 0) < $skill || $siblings === null) {
            return new Attribution(HistoryScope::Account, false);
        }
        $minLevel = (int) config('scarlet.battlenet.min_level');
        $rivals = array_filter($siblings, fn (array $sibling): bool => $sibling['skills'] === null
            ? ($sibling['level'] ?? PHP_INT_MAX) >= $minLevel
            : ($sibling['skills'][$profession] ?? 0) >= $skill);

        return new Attribution($rivals === [] ? HistoryScope::Character : HistoryScope::Account, false);
    }
}
