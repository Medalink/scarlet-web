<?php

namespace App\Support\Card;

/** What one kind of card knows of its entity: whether a signed-out visitor may see it, its version, and its drawing. */
interface CardFace
{
    /**
     * The version of the entity's card, read without drawing it; null when the entity does not exist or its page does
     * not show a signed-out visitor what the card would.
     */
    public function stamp(string $key): ?string;

    /** Draws the card of an entity `stamp()` accepted, from what its page shows a visitor. */
    public function paint(string $key, Canvas $canvas): void;
}
