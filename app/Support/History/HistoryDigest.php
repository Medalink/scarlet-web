<?php

namespace App\Support\History;

use App\Support\Battlenet\AchievementKind;

/**
 * The part of a character's history the website's pages and the install's armory answer both show, picked in one place:
 * the latest milestones, and the Lifetime rows with the way their total splits.
 *
 * @phpstan-import-type Event from HistoryEvent
 * @phpstan-import-type Lifetime from \App\Actions\Public\History\TotalLifetime
 *
 * @phpstan-type Split array{key: string, total: int, scarlet: int, before_scarlet: int, uncounted: int}
 */
final class HistoryDigest
{
    public const int MILESTONES = 5;

    /**
     * The latest character-scope level-ups and Blizzard moments of the answer's events.
     *
     * @param  list<Event>  $events  oldest first, as `ReadCharacterHistory` gives them
     * @return list<Event> newest first, at most `MILESTONES`
     */
    public static function milestones(array $events): array
    {
        $latest = [];
        foreach (array_reverse($events) as $event) {
            if ($event['scope'] === HistoryScope::Character && ($event['kind'] === AchievementKind::Level || $event['source'] === HistorySource::Blizzard)) {
                $latest[] = $event;
            }
            if (count($latest) === self::MILESTONES) {
                break;
            }
        }

        return $latest;
    }

    /**
     * The rows Blizzard counts, each with the part Scarlet recorded, the part from before Scarlet and the part it did not
     * record. Scarlet's part is left out of a row whose whole-life total is none.
     *
     * @param  list<Lifetime>  $rows  the `lifetime` of `ReadCharacterHistory`
     * @return list<Split>
     */
    public static function lifetime(array $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            if ($row['blizzard'] === null) {
                continue;
            }
            $out[] = [
                'key' => $row['key'],
                'total' => $row['total'],
                'scarlet' => ($row['scarlet_total'] ?? 0) > 0 && $row['total'] > 0 ? (int) $row['scarlet_total'] : 0,
                'before_scarlet' => (int) $row['before_scarlet'],
                'uncounted' => (int) $row['uncounted'],
            ];
        }

        return $out;
    }
}
