<?php

namespace App\Support\Battlenet;

/** A character picked for a read: its tier and the requests the read is expected to send (`DueRules::readCost`). */
final readonly class PickedRead
{
    public function __construct(public Subject $tier, public int $cost) {}
}
