<?php

namespace App\Support;

use App\Actions\Rollups\RulesetSummaries;

/** The one definition of what a session earns an hour, read by the records of a character and by the session bands. */
final class SessionRate
{
    /** XP an hour; null when no XP came in or the character began the session at the level cap. A missing level counts as below it. */
    public static function xpPerHour(?int $xp, ?int $levelStart, int|float $seconds): int|float|null
    {
        if ($xp === null || $xp === 0 || ($levelStart ?? 0) >= RulesetSummaries::TARGET_LEVEL) {
            return null;
        }

        return $xp * 3600 / $seconds;
    }

    /** Net copper an hour, signed; null when the economy group was never sent or no money moved. */
    public static function goldPerHour(?int $earned, ?int $spent, int|float $seconds): int|float|null
    {
        if ($earned === null || ($earned === 0 && (int) $spent === 0)) {
            return null;
        }

        return ($earned - (int) $spent) * 3600 / $seconds;
    }

    /**
     * The rate a band shows for what one character did in a run: XP below the cap, gold at it.
     *
     * @return array{kind: RateKind, perHour: int}|null
     */
    public static function of(?int $xp, ?int $earned, ?int $spent, ?int $levelStart, int|float $seconds): ?array
    {
        if (($levelStart ?? 0) < RulesetSummaries::TARGET_LEVEL) {
            $xpHour = self::xpPerHour($xp, $levelStart, $seconds);

            return $xpHour === null ? null : ['kind' => RateKind::Xp, 'perHour' => (int) round($xpHour)];
        }
        $goldHour = self::goldPerHour($earned, $spent, $seconds);

        return $goldHour === null ? null : ['kind' => RateKind::Gold, 'perHour' => (int) round($goldHour)];
    }
}
