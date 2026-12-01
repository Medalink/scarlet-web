<?php

namespace App\Support;

use App\Models\RulesetKind;
use App\View\Format;

/**
 * The figures of Legacy Tree ROI: which summed columns each reads, how a rate reads and how the change between two
 * rates is written. A new figure is a case here and its sums in App\Actions\Public\LegacyTreeRoi.
 */
enum LegacyFigure: string
{
    case Xp = 'xp';
    case Gold = 'gold';
    case Deaths = 'deaths';
    case Survival = 'survival';

    /**
     * The figures a ruleset's page shows: deaths an hour, or survival an hour where one death ends a character.
     *
     * @return list<self>
     */
    public static function of(?RulesetKind $kind): array
    {
        return [self::Xp, self::Gold, $kind === RulesetKind::Hardcore ? self::Survival : self::Deaths];
    }

    public function label(): string
    {
        return match ($this) {
            self::Xp => 'XP an hour',
            self::Gold => 'Gold an hour',
            self::Deaths => 'Deaths an hour',
            self::Survival => 'Survival an hour',
        };
    }

    /** The prefix of the figure's summed columns in App\Actions\Public\LegacyTreeRoi: `{column}_ms` hours of play and `{column}_n` what they add up to. Survival is read from the deaths. */
    public function column(): string
    {
        return match ($this) {
            self::Xp => 'xp',
            self::Gold => 'gold',
            self::Deaths, self::Survival => 'deaths',
        };
    }

    /** The figure's value from its total over one hour of play. */
    public function value(float $perHour): float
    {
        return match ($this) {
            self::Survival => max(0.0, 1.0 - $perHour),
            default => $perHour,
        };
    }

    public function format(float $value): string
    {
        return match ($this) {
            self::Xp => Format::number($value),
            self::Gold => Format::moneyText($value),
            self::Deaths => Format::number($value, 2),
            self::Survival => Format::percent($value, 1),
        };
    }

    /** What the change from `$before` to `$after` reads as: a share of the earlier value, or points of survival; null when there is nothing to divide by. */
    public function change(float $before, float $after): ?string
    {
        if ($this === self::Survival) {
            return sprintf('%+.1f points', ($after - $before) * 100);
        }

        return $before > 0 ? sprintf('%+.0f%%', ($after - $before) / $before * 100) : null;
    }
}
