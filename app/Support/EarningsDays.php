<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/** The bars of the day chart of the earnings page (docs/DESIGN.md, Your professions). */
final class EarningsDays
{
    /** An all-time span of this many days or more is drawn a week to a bar. */
    public const int DAILY_SPAN = 60;

    private const int WEEK = 7;

    /**
     * What each day made, as a list of UTC days: every day of the period's calendar days, or for all time the days from the
     * first with a row to the last, each bar a week when the span reaches DAILY_SPAN days. A weekly bar is named by its first day.
     * `value` is the day at the chosen basis and `other` the same day at the other.
     *
     * @param  array<string, int>  $byDay  the value of each UTC day that has one
     * @param  array<string, int>  $otherByDay  the value of each UTC day at the other basis
     * @return array{weekly: bool, list: list<array{day: string, value: int, other: int}>}
     */
    public static function build(array $byDay, array $otherByDay, EarningsPeriod $period, Carbon $today): array
    {
        $count = $period->days();
        if ($count !== null) {
            return ['weekly' => false, 'list' => self::span($byDay, $otherByDay, $today->copy()->subDays($count - 1), $today)];
        }
        $days = array_keys($byDay + $otherByDay);
        if ($days === []) {
            return ['weekly' => false, 'list' => []];
        }
        sort($days);
        $first = Carbon::parse((string) $days[0], 'UTC')->startOfDay();
        $last = Carbon::parse((string) $days[count($days) - 1], 'UTC')->startOfDay();
        if ((int) $first->diffInDays($last) + 1 < self::DAILY_SPAN) {
            return ['weekly' => false, 'list' => self::span($byDay, $otherByDay, $first, $last)];
        }
        $list = [];
        for ($start = $first->copy(); $start->lte($last); $start->addDays(self::WEEK)) {
            $week = self::span($byDay, $otherByDay, $start, $start->copy()->addDays(self::WEEK - 1));
            $list[] = ['day' => $start->toDateString(), 'value' => array_sum(array_column($week, 'value')), 'other' => array_sum(array_column($week, 'other'))];
        }

        return ['weekly' => true, 'list' => $list];
    }

    /**
     * @param  array<string, int>  $byDay
     * @param  array<string, int>  $otherByDay
     * @return list<array{day: string, value: int, other: int}>
     */
    private static function span(array $byDay, array $otherByDay, Carbon $from, Carbon $to): array
    {
        $rows = [];
        for ($day = $from->copy(); $day->lte($to); $day->addDay()) {
            $rows[] = ['day' => $day->toDateString(), 'value' => $byDay[$day->toDateString()] ?? 0, 'other' => $otherByDay[$day->toDateString()] ?? 0];
        }

        return $rows;
    }
}
