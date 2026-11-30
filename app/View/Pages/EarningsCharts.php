<?php

namespace App\View\Pages;

use App\View\Charts;
use App\View\Dates;
use App\View\Format;

/** The two charts of the earnings page: the worth of each day, and the market price of one item over its last 30 days. */
final class EarningsCharts
{
    private const int GOLD = 10000;

    private const int SILVER = 100;

    private const int DAY_TICKS = 4;

    private const int MIN_BARS = 7;

    private const float DOT = 2.5;

    private const float NOW_DOT = 4.5;

    /**
     * What each day, or each week from its first day, made, as bars of gold, or of silver while no bar made a gold; a day
     * that lost money draws no bar and says so in its note. Each bar carries a tick at the value of the same day at the
     * other price basis. Null when no day made anything.
     *
     * @param  list<array{day: string, value: int, other: int}>  $days
     * @return array{spec: array<string, mixed>}|null
     */
    public static function days(array $days, bool $weekly = false): ?array
    {
        $values = array_column($days, 'value');
        $top = $values === [] ? 0 : max($values);
        if ($top <= 0) {
            return null;
        }
        $reach = max($top, ...array_column($days, 'other'));
        [$unit, $suffix] = self::unit($reach);
        $axis = Axis::nice($reach / $unit);
        $data = [];
        $say = [];
        foreach ($days as $i => $row) {
            $data[] = [$i, round(max(0, $row['value']) / $unit, 3), null, null, $row['other'] > 0 ? round($row['other'] / $unit, 3) : null];
            $say[] = [($weekly ? 'Week of ' : '').Dates::text($row['day']), ': '.Format::moneyText($row['value'])];
        }
        $best = (int) array_search($top, $values, true);
        $span = max(count($days), self::MIN_BARS);
        $from = (count($days) - $span) / 2 - 0.5;
        $spec = Charts::bars(
            ['w' => 640, 'h' => 240, 'x0' => $from, 'x1' => $from + $span, 'y1' => $axis['max'], 'yt' => Charts::ticks($axis['ticks'], $suffix), 'xt' => self::dayTicks($days), 'tickCls' => 'alt'],
            $data, '', $say, $best,
        );

        return ['spec' => $spec];
    }

    /**
     * The median market price of an item on each day it was priced, as a line in gold or silver. A dot sized by the units
     * marks each day the item was gathered or crafted, a dashed line the average price at the time and an accent dot today's
     * value; the average and today's value are left out when null.
     *
     * @param  list<array{day: string, copper: int}>  $days
     * @param  array<string, int>  $hauls  the units gathered or crafted on each UTC day
     * @return array{spec: array<string, mixed>, low: int, high: int, hauled: bool}|null
     */
    public static function price(array $days, array $hauls = [], ?int $average = null, ?int $now = null): ?array
    {
        if ($days === []) {
            return null;
        }
        $coppers = array_column($days, 'copper');
        $reach = max([...$coppers, $average ?? 0, $now ?? 0]);
        [$unit, $suffix] = self::unit($reach);
        $axis = Axis::nice($reach / $unit);
        $guides = $average === null ? [] : [['cls' => 'avg', 'y' => round($average / $unit, 3)]];
        $dots = [];
        foreach ($days as $i => $row) {
            if (isset($hauls[$row['day']])) {
                $dots[] = ['cls' => 'gd', 'x' => $i, 'y' => round($row['copper'] / $unit, 3), 'r' => round(self::DOT + sqrt($hauls[$row['day']]) / 2, 2)];
            }
        }
        $hauled = $dots !== [];
        if ($now !== null) {
            $dots[] = ['cls' => 'nowd', 'x' => count($days) - 1, 'y' => round($now / $unit, 3), 'r' => self::NOW_DOT];
        }
        $points = [];
        $say = [];
        foreach ($days as $i => $row) {
            $points[] = [$i, round($row['copper'] / $unit, 3)];
            $say[] = [Dates::text($row['day']), ': '.Format::moneyText($row['copper'])];
        }
        $last = max(1, count($days) - 1);
        $spec = Charts::line(
            ['w' => 400, 'h' => 200, 'x0' => 0, 'x1' => $last, 'y1' => $axis['max'], 'yt' => Charts::ticks($axis['ticks'], $suffix), 'xt' => self::dayTicks($days), 'guides' => $guides, 'dots' => $dots],
            [['cls' => 'a', 'pts' => $points]], $say, count($points) - 1,
        );

        return ['spec' => $spec, 'low' => min($coppers), 'high' => max($coppers), 'hauled' => $hauled];
    }

    /** @return array{0: int, 1: string} */
    private static function unit(int $top): array
    {
        return $top >= self::GOLD ? [self::GOLD, 'g'] : [self::SILVER, 's'];
    }

    /**
     * @param  list<array{day: string}>  $days
     * @return list<array{0: int, 1: string}>
     */
    private static function dayTicks(array $days): array
    {
        $last = count($days) - 1;
        $steps = max(1, min(self::DAY_TICKS, intdiv($last, 2)));
        $at = array_unique(array_map(fn (int $step): int => (int) round($step * $last / $steps), range(0, $steps)));

        return array_values(array_map(fn (int $i): array => [$i, Dates::text($days[$i]['day'])], $at));
    }
}
