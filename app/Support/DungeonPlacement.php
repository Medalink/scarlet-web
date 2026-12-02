<?php

namespace App\Support;

/**
 * Where a kill place lies on a dungeon floor picture (docs/DESIGN.md, Maps, Kill places). Positions are in yards of the
 * instance's map; the picture lies on it by `yards`: east and south of its top-left corner and across it.
 */
final class DungeonPlacement
{
    /** The edge of the map the east and south distances count from. */
    public const float EDGE = 17066.67;

    public const int WIDTH = 1002;

    public const int HEIGHT = 668;

    /**
     * The picture's share across and down, or null when the point is not on it.
     *
     * @param  array{east: float, south: float, across: float}  $yards
     * @return array{0: float, 1: float}|null
     */
    public static function onFloor(float $x, float $y, array $yards): ?array
    {
        $across = $yards['across'];
        if ($across <= 0) {
            return null;
        }
        $px = ((self::EDGE - $y) - $yards['east']) / $across;
        $py = ((self::EDGE - $x) - $yards['south']) / ($across * self::HEIGHT / self::WIDTH);

        return $px < 0 || $px > 1 || $py < 0 || $py > 1 ? null : [$px, $py];
    }

    /**
     * The plans a point lies on (docs/DESIGN.md, Maps, Kill places on plans). A plan has floor at a point when its frame
     * holds it and its mask, if it has one, is set there. With a height z the answer is the one plan with floor whose cut
     * is the lowest above z, or, above every such cut, the one with the highest cut; with no height, every plan with
     * floor. When no plan has floor there but some frame holds the point, the frames alone decide by the same rule.
     * Floors that are not plans are left out. Each answer is the floor's index and the share across and down.
     *
     * @param  list<array{plan: bool, cut: float|null, yards: array{east: float, south: float, across: float}|null, mask: DungeonFloorMask|null}>  $floors
     * @return list<array{0: int, 1: float, 2: float}>
     */
    public static function onPlans(float $x, float $y, ?float $z, array $floors): array
    {
        $held = [];
        $drawn = [];
        foreach ($floors as $i => $floor) {
            $at = $floor['plan'] && $floor['yards'] !== null && ($z === null || $floor['cut'] !== null) ? self::onFloor($x, $y, $floor['yards']) : null;
            if ($at === null) {
                continue;
            }
            $held[] = [$i, $at[0], $at[1]];
            if ($floor['mask'] === null || $floor['mask']->has($at[0], $at[1])) {
                $drawn[] = [$i, $at[0], $at[1]];
            }
        }
        $held = $drawn !== [] ? $drawn : $held;
        if ($z === null || $held === []) {
            return $held;
        }
        usort($held, fn (array $a, array $b): int => $floors[$a[0]]['cut'] <=> $floors[$b[0]]['cut']);

        return [array_find($held, fn (array $hit): bool => $floors[$hit[0]]['cut'] > $z) ?? $held[count($held) - 1]];
    }

    /**
     * The level of a height in tenths of a yard: how many of the ascending `$cuts` (tenths) lie at or below it, the same
     * count `width_bucket(z, cuts)` makes in SQL. Null when there is no height.
     *
     * @param  list<int>  $cuts
     */
    public static function level(array $cuts, ?int $z): ?int
    {
        return $z === null ? null : count(array_filter($cuts, fn (int $cut): bool => $cut <= $z));
    }

    /**
     * A height, in yards, that lies in a level: the cut just under it, and any height below every cut for level 0.
     *
     * @param  list<int>  $cuts
     */
    public static function levelHeight(array $cuts, ?int $level): ?float
    {
        if ($level === null) {
            return null;
        }

        if ($level === 0) {
            return -INF;
        }

        return isset($cuts[$level - 1]) ? $cuts[$level - 1] / 10 : INF;
    }

    /**
     * The sheet of points that lie on no picture: the east and south distances of each, in yards.
     *
     * @return array{0: float, 1: float}
     */
    public static function sheet(float $x, float $y): array
    {
        return [self::EDGE - $y, self::EDGE - $x];
    }
}
