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
     *
     * @param  array<string, int>  $byDay  the value of each UTC day that has one
     * @return array{weekly: bool, list: list<array{day: string, value: int}>}
     */
    public static function build(array $byDay, EarningsPeriod $period, Carbon $today): array
    {
        $count = $period->days();
        if ($count !== null) {
            return ['weekly' => false, 'list' => self::span($byDay, $today->copy()->subDays($count - 1), $today)];
        }
        if ($byDay === []) {
            return ['weekly' => false, 'list' => []];
        }
        $first = Carbon::parse((string) array_key_first($byDay), 'UTC')->startOfDay();
        $last = Carbon::parse((string) array_key_last($byDay), 'UTC')->startOfDay();
        if ((int) $first->diffInDays($last) + 1 < self::DAILY_SPAN) {
            return ['weekly' => false, 'list' => self::span($byDay, $first, $last)];
        }
        $list = [];
        for ($start = $first->copy(); $start->lte($last); $start->addDays(self::WEEK)) {
            $list[] = ['day' => $start->toDateString(), 'value' => array_sum(array_column(self::span($byDay, $start, $start->copy()->addDays(self::WEEK - 1)), 'value'))];
        }

        return ['weekly' => true, 'list' => $list];
    }

    /**
     * @param  array<string, int>  $byDay
     * @return list<array{day: string, value: int}>
     */
    private static function span(array $byDay, Carbon $from, Carbon $to): array
    {
        $rows = [];
        for ($day = $from->copy(); $day->lte($to); $day->addDay()) {
            $rows[] = ['day' => $day->toDateString(), 'value' => $byDay[$day->toDateString()] ?? 0];
        }

        return $rows;
    }
}
