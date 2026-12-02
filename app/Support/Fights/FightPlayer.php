<?php

namespace App\Support\Fights;

/** One upload's row for a player of a fight, and how much of the fight that upload saw of them (`$weight`). */
final readonly class FightPlayer
{
    public function __construct(
        public int $p,
        public string $guid,
        public ?string $name,
        public ?string $classFile,
        public int $weight,
    ) {}
}
