<?php

namespace App\Support\Card;

/** What a face found for a key: the entity's canonical key (the one address of its card), its stamp, and the entity it resolved once, handed on to `paint()` so the drawing is of the entity the stamp was read from. */
final readonly class CardSubject
{
    public function __construct(
        public string $key,
        public string $stamp,
        public mixed $entity,
    ) {}
}
