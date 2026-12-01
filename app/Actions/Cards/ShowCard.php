<?php

namespace App\Actions\Cards;

use App\Support\Card\Canvas;
use App\Support\Card\CardFaces;
use App\Support\Card\CardKind;
use App\Support\Card\CardStore;

/** The card of one page: the file drawn for its entity as it is now, built the first time anyone asks and kept until the entity changes. */
class ShowCard
{
    public function __construct(private readonly CardFaces $faces, private readonly CardStore $store) {}

    /** @return array{path: string, stamp: string}|null null when the page does not show a signed-out visitor what its card would */
    public function handle(CardKind $kind, string $key): ?array
    {
        $face = $this->faces->of($kind);
        $stamp = $face->stamp($key);
        if ($stamp === null) {
            return null;
        }
        $path = $this->store->path($kind, $key, $stamp);
        if (! is_file($path)) {
            $canvas = new Canvas;
            $face->paint($key, $canvas);
            $this->store->keep($kind, $key, $stamp, $canvas->png());
        }

        return ['path' => $path, 'stamp' => $stamp];
    }
}
