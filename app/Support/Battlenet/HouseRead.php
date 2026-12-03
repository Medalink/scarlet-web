<?php

namespace App\Support\Battlenet;

use Carbon\CarbonImmutable;

/** What reading one auction house gave: its listings and the time of its scan (its Last-Modified) on `Ok`, nothing else. */
final readonly class HouseRead
{
    public function __construct(
        public Outcome $outcome,
        public ?AuctionBook $book = null,
        public ?CarbonImmutable $modifiedAt = null,
        public ?int $retryAfter = null,
    ) {}

    public static function of(Outcome $outcome, ?int $retryAfter = null): self
    {
        return new self($outcome, retryAfter: $retryAfter);
    }
}
