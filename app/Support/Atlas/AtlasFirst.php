<?php

namespace App\Support\Atlas;

use Carbon\CarbonImmutable;

/** The earliest counted row of an id: when, the zone it was in and the character's name, null unless that character is public and plausible. */
final readonly class AtlasFirst
{
    public function __construct(public CarbonImmutable $at, public ?int $zoneId, public ?string $by) {}
}
