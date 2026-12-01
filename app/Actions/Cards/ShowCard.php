<?php

namespace App\Actions\Cards;

use App\Support\Card\Canvas;
use App\Support\Card\CardFaces;
use App\Support\Card\CardGone;
use App\Support\Card\CardKind;
use App\Support\Card\CardStore;

/** The card of one page: the file drawn for its entity as it is now, built the first time anyone asks and kept until the entity changes. Only the canonical key of an entity has a card, so one entity never has two files. */
class ShowCard
{
    public function __construct(private readonly CardFaces $faces, private readonly CardStore $store) {}

    /** @return array{png: string, stamp: string}|null null when the page does not show a signed-out visitor what its card would */
    public function handle(CardKind $kind, string $key): ?array
    {
        $face = $this->faces->of($kind);
        $subject = $face->open($key);
        if ($subject === null || $subject->key !== $key) {
            return null;
        }
        $png = $this->store->read($kind, $subject->key, $subject->stamp);
        if ($png === null) {
            $canvas = new Canvas;
            try {
                $face->paint($subject, $canvas);
            } catch (CardGone) {
                return null;
            }
            $png = $canvas->png();
            $this->store->keep($kind, $subject->key, $subject->stamp, $png);
        }

        return ['png' => $png, 'stamp' => $subject->stamp];
    }
}
