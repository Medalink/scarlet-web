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
     * The sheet of points that lie on no picture: the east and south distances of each, in yards.
     *
     * @return array{0: float, 1: float}
     */
    public static function sheet(float $x, float $y): array
    {
        return [self::EDGE - $y, self::EDGE - $x];
    }
}
