<?php

namespace App\Support\History;

use App\Support\Battlenet\AchievementKind;
use Illuminate\Support\Carbon;

/**
 * One dated moment of a character's history. `at` is when it happened, or when it was seen to have happened; `from` is
 * set only for a snapshot window ("between login `from` and login `at`"). `kind` is an `AchievementKind`, or `first_seen`
 * for the first time Scarlet saw the character. `agrees` names the Blizzard achievement whose time matched a moment
 * Scarlet saw exactly.
 *
 * @phpstan-type Event array{at: Carbon, from: Carbon|null, kind: AchievementKind|string, label: string, value: int|null, source: HistorySource, scope: HistoryScope, agrees: string|null}
 */
final class HistoryEvent
{
    public const string FIRST_SEEN = 'first_seen';

    /** @return Event */
    public static function make(Carbon $at, AchievementKind|string $kind, string $label, ?int $value, HistorySource $source, HistoryScope $scope, ?Carbon $from = null, ?string $agrees = null): array
    {
        return ['at' => $at, 'from' => $from, 'kind' => $kind, 'label' => $label, 'value' => $value, 'source' => $source, 'scope' => $scope, 'agrees' => $agrees];
    }
}
