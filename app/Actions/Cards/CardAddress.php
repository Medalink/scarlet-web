<?php

namespace App\Actions\Cards;

use App\Support\Card\CardFaces;
use App\Support\Card\CardKind;

/** Where a page's card is: its address at the entity's current stamp, or null when the page keeps the site's share image. */
class CardAddress
{
    public function __construct(private readonly CardFaces $faces) {}

    public function handle(CardKind $kind, string $key): ?string
    {
        $subject = $this->faces->of($kind)->open($key);

        return $subject === null ? null : $kind->url($subject->key, $subject->stamp);
    }
}
