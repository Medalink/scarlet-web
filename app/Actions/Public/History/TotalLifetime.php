<?php

namespace App\Actions\Public\History;

use App\Models\BnetCharacterSnapshot;
use App\Models\Character;
use App\Support\History\LifetimeStat;
use Illuminate\Support\Carbon;

/**
 * Kills, quests and deaths over a character's whole life: Blizzard's count at the latest snapshot plus what Scarlet
 * counted after that login, with the gap between the two counts up to that login named for what it is (docs/DESIGN.md,
 * History, Lifetime totals).
 *
 * @phpstan-type Lifetime array{key: string, total: int, blizzard: int|null, blizzard_at: Carbon|null, scarlet_after: int|null, scarlet_total: int|null, uncounted: int|null, before_scarlet: int|null}
 */
class TotalLifetime
{
    /**
     * @param  Carbon|null  $earliest  the time of the character's earliest Blizzard achievement
     * @return list<Lifetime>
     */
    public function handle(?Character $scarlet, ?BnetCharacterSnapshot $latest, ?Carbon $earliest): array
    {
        $rows = [];
        foreach (LifetimeStat::cases() as $stat) {
            $row = $this->one($stat, $scarlet, $latest, $earliest);
            if ($row !== null) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    /** @return Lifetime|null null when neither Scarlet nor the snapshot holds the figure */
    private function one(LifetimeStat $stat, ?Character $scarlet, ?BnetCharacterSnapshot $latest, ?Carbon $earliest): ?array
    {
        $figure = $latest?->figures['stats'][$stat->statistic()] ?? null;
        $blizzard = is_numeric($figure) ? (int) $figure : null;
        $at = $blizzard === null ? null : $latest->login_at->utc();
        $total = $after = null;
        if ($scarlet !== null) {
            $rows = $stat->rows($scarlet->id);
            $counts = $at === null ? $rows->selectRaw('count(*) as total')->first() : $rows->selectRaw('count(*) as total, count(*) filter (where at > ?) as after', [$at])->first();
            $total = (int) ($counts->total ?? 0);
            $after = $at === null ? null : (int) ($counts->after ?? 0);
        }
        if ($blizzard === null && $total === null) {
            return null;
        }
        $gap = $blizzard === null || $total === null ? null : max(0, $blizzard - ($total - (int) $after));
        $before = $gap !== null && $this->beforeScarlet($scarlet, $earliest);

        return [
            'key' => $stat->value,
            'total' => $blizzard === null ? (int) $total : max($blizzard + (int) $after, (int) $total),
            'blizzard' => $blizzard,
            'blizzard_at' => $at,
            'scarlet_after' => $after,
            'scarlet_total' => $total,
            'uncounted' => $gap === null ? null : ($before ? 0 : $gap),
            'before_scarlet' => $gap === null ? null : ($before ? $gap : 0),
        ];
    }

    /** Whether Scarlet came to the character after it had already begun: first seen above level 1, or after Blizzard's earliest achievement. */
    private function beforeScarlet(?Character $scarlet, ?Carbon $earliest): bool
    {
        if ($scarlet === null) {
            return false;
        }

        return ($scarlet->first_level ?? 1) > 1 || ($scarlet->first_seen_at !== null && $earliest !== null && $scarlet->first_seen_at->isAfter($earliest));
    }
}
