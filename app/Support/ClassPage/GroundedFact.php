<?php

namespace App\Support\ClassPage;

use App\Support\PlayerClass;

/** A fact from the character's own data that fills a scene prop its class builder leaves unused: the class, the prop's key and the line it carries. */
enum GroundedFact: string
{
    case MostCast = 'most-cast';
    case TopCrest = 'top-crest';
    case Signature = 'signature';

    public function class(): PlayerClass
    {
        return match ($this) {
            self::MostCast => PlayerClass::Mage,
            self::TopCrest => PlayerClass::Paladin,
            self::Signature => PlayerClass::Warrior,
        };
    }

    public function key(): string
    {
        return match ($this) {
            self::MostCast => 'books',
            self::TopCrest => 'banner',
            self::Signature => 'brazier',
        };
    }

    public function text(): string
    {
        return match ($this) {
            self::MostCast => 'The spell cast most',
            self::TopCrest => 'The highest feat crest',
            self::Signature => 'The signature profession',
        };
    }
}
