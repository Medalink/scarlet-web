<?php

namespace App\Support\Compare;

/** One side of a comparison: a character or a class. A side that is not found has no label of its own and no link. */
final readonly class Side
{
    public function __construct(
        public bool $found,
        public string $label,
        public ?string $href = null,
        public ?string $class = null,
        public ?string $name = null,
    ) {}
}
