<?php

namespace App\Support;

/**
 * The cells of a plan picture where the plan draws floor (docs/DESIGN.md, Maps, Kill places on plans). The picture is
 * 2004 by 1336; the grid has squares of `cell` picture pixels, one bit each, row by row from the top left, least
 * significant bit first. A set bit already counts the 8 neighbours of the square, so a point is tested in one square.
 * The bits are decoded the first time a point is asked for; bits that do not decode to the grid's length read as floor
 * everywhere, as no mask does, and the map build (tools/map-tiles/dungeons.mjs) refuses such a mask.
 */
final class DungeonFloorMask
{
    public const int PICTURE_WIDTH = 2004;

    public const int PICTURE_HEIGHT = 1336;

    private ?string $bytes = null;

    private function __construct(
        private readonly int $cell,
        private readonly int $width,
        private readonly int $height,
        private readonly string $bits,
    ) {}

    /** The mask a floor of `dungeons.json` holds, or null when it has none or the one it has does not fit its grid. */
    public static function fromFloor(mixed $mask): ?self
    {
        if (! is_array($mask) || ! is_int($mask['cell'] ?? null) || ! is_int($mask['width'] ?? null) || ! is_int($mask['height'] ?? null) || ! is_string($mask['bits'] ?? null)) {
            return null;
        }
        $cell = $mask['cell'];
        if ($cell < 1 || $mask['width'] !== (int) ceil(self::PICTURE_WIDTH / $cell) || $mask['height'] !== (int) ceil(self::PICTURE_HEIGHT / $cell)) {
            return null;
        }

        return new self($cell, $mask['width'], $mask['height'], $mask['bits']);
    }

    /** Whether the plan draws floor at the point, given as shares of the picture across and down, 0 to 1. */
    public function has(float $px, float $py): bool
    {
        $bytes = $this->bytes ??= $this->decode();
        $column = max(0, min($this->width - 1, (int) floor($px * self::PICTURE_WIDTH / $this->cell)));
        $row = max(0, min($this->height - 1, (int) floor($py * self::PICTURE_HEIGHT / $this->cell)));
        $n = $row * $this->width + $column;

        return (ord($bytes[$n >> 3]) >> ($n & 7) & 1) === 1;
    }

    private function decode(): string
    {
        $bytes = base64_decode($this->bits, true);

        return $bytes !== false && strlen($bytes) === intdiv($this->width * $this->height + 7, 8) ? $bytes : str_repeat("\xFF", intdiv($this->width * $this->height + 7, 8));
    }
}
