<?php

namespace App\Support;

/**
 * Which prices the earnings page and the map's Best places count in (docs/DESIGN.md, Your professions): `now` values each
 * item at today's price, `then` at its price on the UTC day it was gathered or crafted. It is the `prices` query parameter.
 */
enum PriceBasis: string
{
    case Now = 'now';
    case Then = 'then';

    /** The other basis, the one a figure is compared with. */
    public function other(): self
    {
        return $this === self::Now ? self::Then : self::Now;
    }
}
