<?php

namespace App\Support\Card;

/** What one kind of card knows of its entity: whether a signed-out visitor may see it, its version, and its drawing. */
interface CardFace
{
    /**
     * The entity of a key and the version of its card, read without drawing it; null when the entity does not exist or
     * its page does not show a signed-out visitor what the card would.
     */
    public function open(string $key): ?CardSubject;

    /**
     * Draws the card of the entity `open()` resolved, from what its page shows a visitor.
     *
     * @throws CardGone when what the card draws on is no longer shown
     */
    public function paint(CardSubject $subject, Canvas $canvas): void;
}
