<?php

namespace App\View\Pages;

use App\Support\PriceBasis;
use App\View\Format;
use Illuminate\Support\HtmlString;

/** The marks the earnings page and the map list put on a figure that has a value at both price bases (docs/DESIGN.md, Your professions). */
final class PriceMarks
{
    /** A move under this share of the price at the time is no change. */
    private const float SAME = 0.005;

    private const string RISE = '▲';

    private const string FALL = '▼';

    /**
     * How far the price moved, as (current - at the time) / at the time: the share, or null when the value at the time is
     * missing or the move is under half a percent.
     */
    public static function move(int|float $chosen, int|float $other, PriceBasis $basis): ?float
    {
        $now = $basis === PriceBasis::Now ? $chosen : $other;
        $then = $basis === PriceBasis::Now ? $other : $chosen;
        if ($then <= 0 || $now <= 0) {
            return null;
        }
        $move = ($now - $then) / $then;

        return abs($move) < self::SAME ? null : $move;
    }

    /** The chip of a move: an arrow and the percent, green up and amber down; null when there is no change. */
    public static function chip(int|float $chosen, int|float $other, PriceBasis $basis): ?HtmlString
    {
        $move = self::move($chosen, $other, $basis);

        return $move === null ? null : self::chipOf($move);
    }

    /** The "Price change" cell: the chip, "same" when the price held, or a dash when either basis has no value. */
    public static function change(int|float|null $chosen, int|float|null $other, PriceBasis $basis): HtmlString
    {
        if ($chosen === null || $other === null || $chosen <= 0 || $other <= 0) {
            return new HtmlString('–');
        }

        return self::chip($chosen, $other, $basis) ?? new HtmlString('<span class="chg flat">same</span>');
    }

    public static function chipOf(float $move): HtmlString
    {
        $percent = abs($move) * 100;

        return new HtmlString(sprintf('<span class="chg %s">%s %s%%</span>', $move > 0 ? 'up' : 'dn', $move > 0 ? self::RISE : self::FALL, $percent < 10 ? number_format($percent, 1) : number_format(round($percent))));
    }

    /** "was 12g" at the current prices, "now 12g" at the prices at the time. */
    public static function was(int|float $other, PriceBasis $basis): HtmlString
    {
        return new HtmlString(e($basis === PriceBasis::Now ? 'was ' : 'now ').Format::balance((int) round($other)));
    }

    /** The line under a figure of the strip and the callout cards: the chip and the other value; null when the figure did not move. */
    public static function under(int|float $chosen, int|float $other, PriceBasis $basis): ?HtmlString
    {
        $chip = self::chip($chosen, $other, $basis);

        return $chip === null ? null : new HtmlString('<span class="fd">'.$chip.'<span>'.self::was($other, $basis).'</span></span>');
    }

    /** The chip and the other value after a figure in a row. */
    public static function after(int|float $chosen, int|float $other, PriceBasis $basis): HtmlString
    {
        $chip = self::chip($chosen, $other, $basis);

        return new HtmlString($chip === null ? '' : ' '.$chip.' '.self::mutedWas($chosen, $other, $basis));
    }

    /** The other value in muted small text, "was 12g" or "now 12g"; null when the price did not move. */
    public static function mutedWas(int|float $chosen, int|float $other, PriceBasis $basis): ?HtmlString
    {
        return self::move($chosen, $other, $basis) === null ? null : new HtmlString('<small class="mut">'.self::was($other, $basis).'</small>');
    }

    /** The rank-move marker: how far a place moved between the two bases; null when it kept its rank. */
    public static function rankMove(int $rank, ?int $other, PriceBasis $basis): ?HtmlString
    {
        if ($other === null) {
            return null;
        }
        $then = $basis === PriceBasis::Now ? $other : $rank;
        $now = $basis === PriceBasis::Now ? $rank : $other;
        $steps = $then - $now;
        if ($steps === 0) {
            return null;
        }

        return new HtmlString(sprintf(
            '<span class="chg mvr %s" title="%s">%s%d</span>',
            $steps > 0 ? 'up' : 'dn',
            e("Ranked {$then} at the time, {$now} at current prices"),
            $steps > 0 ? self::RISE : self::FALL,
            abs($steps),
        ));
    }
}
