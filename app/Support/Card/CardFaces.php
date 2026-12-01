<?php

namespace App\Support\Card;

/** The face of each kind of card. */
final class CardFaces
{
    public function of(CardKind $kind): CardFace
    {
        return match ($kind) {
            CardKind::Character => app(CharacterFace::class),
            CardKind::Session => app(SessionFace::class),
            CardKind::Item => app(ItemFace::class),
            CardKind::Dungeon => app(DungeonFace::class),
            CardKind::Feat => app(FeatFace::class),
            CardKind::Hardcore => app(HardcoreFace::class),
        };
    }
}
