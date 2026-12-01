<?php

namespace App\Support\Compare;

/** Which side of a compared figure is ahead when its number is the larger or the smaller. */
enum Better: string
{
    case Lower = 'lower';
    case Higher = 'higher';
    case Neither = 'neither';

    /** The index, 0 or 1, of the side that leads; null for a tie and for a figure where neither direction is better. */
    public function lead(float $a, float $b): ?int
    {
        if ($this === self::Neither || $a === $b) {
            return null;
        }

        return ($this === self::Lower) === ($a < $b) ? 0 : 1;
    }
}
