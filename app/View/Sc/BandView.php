<?php

namespace App\View\Sc;

use App\Support\RateKind;
use App\View\Format;
use Illuminate\Support\HtmlString;

/** The words and shapes of a session band that the card draws from its read model. */
final class BandView
{
    /** The most tiles of the Survey sheet a band draws behind its route. */
    public const int MOST_TILES = 12;

    /** The strip along the bottom of the map, in pixels, that the route stays clear of: the zone label is written there. */
    public const int ZONE_STRIP = 26;

    public const int COLUMNS_WIDTH = 190;

    public const int COLUMNS_HEIGHT = 30;

    private const float COLUMN_GAP = 2.0;

    /**
     * The figure of a rate: the XP an hour as a number, the gold an hour as coins, with a minus sign only for a loss.
     *
     * @param  array{kind: RateKind, perHour: int}  $rate
     */
    public static function figure(array $rate): HtmlString
    {
        return $rate['kind'] === RateKind::Gold ? Format::money($rate['perHour'], signed: $rate['perHour'] < 0) : new HtmlString(e(Format::number($rate['perHour'])));
    }

    /**
     * What a cast member after the first adds to its row: "11,200 XP an hour" or "31g 40s an hour", with a minus sign only for a loss.
     *
     * @param  array{kind: RateKind, perHour: int}  $rate
     */
    public static function text(array $rate): HtmlString
    {
        if ($rate['kind'] === RateKind::Gold) {
            return new HtmlString(Format::money($rate['perHour'], signed: $rate['perHour'] < 0)->toHtml().' an hour');
        }

        return new HtmlString(e(Format::number($rate['perHour'])).' '.e($rate['kind']->label()));
    }

    /**
     * What a gold session adds to its totals: the coins earned and the coins spent, a zero left out.
     *
     * @return list<array{0: HtmlString, 1: string}>
     */
    public static function coins(int $earned, int $spent): array
    {
        $coins = [];
        if ($earned > 0) {
            $coins[] = [Format::money($earned), 'earned'];
        }
        if ($spent > 0) {
            $coins[] = [Format::money($spent), 'spent'];
        }

        return $coins;
    }

    /**
     * "50" for a character that stayed at a level, "48 to 50" for one that gained.
     *
     * @param  array{0: int, 1: int}  $level
     */
    public static function level(array $level): string
    {
        return $level[0] === $level[1] ? (string) $level[1] : $level[0].' to '.$level[1];
    }

    /**
     * The columns of the hero as rectangles in a box of COLUMNS_WIDTH by COLUMNS_HEIGHT: a column of nothing is a thin grey stub.
     *
     * @param  list<int>  $columns
     * @return list<array{x: float, y: float, width: float, height: float, empty: bool}>
     */
    public static function bars(array $columns): array
    {
        if ($columns === []) {
            return [];
        }
        $step = self::COLUMNS_WIDTH / count($columns);
        $width = round($step - self::COLUMN_GAP, 2);
        $max = max(1, max($columns));
        $bars = [];
        foreach ($columns as $i => $value) {
            $height = $value > 0 ? max(1.5, round($value / $max * self::COLUMNS_HEIGHT, 2)) : 1.5;
            $bars[] = ['x' => round($i * $step, 2), 'y' => round(self::COLUMNS_HEIGHT - $height, 2), 'width' => $width, 'height' => $height, 'empty' => $value === 0];
        }

        return $bars;
    }
}
