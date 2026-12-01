<?php

namespace App\Support\Card;

/** A kind of page that has a preview card: the first segment of `/cards/{kind}/{key}.png`. */
enum CardKind: string
{
    case Character = 'character';
    case Session = 'session';
    case Item = 'item';
    case Dungeon = 'dungeon';
    case Feat = 'feat';
    case Hardcore = 'hardcore';

    /** The address of a card at one stamp: `/cards/character/Name-Surname.png?v=0f3a…`. */
    public function url(string $key, string $stamp): string
    {
        return '/cards/'.$this->value.'/'.rawurlencode($key).'.png?v='.$stamp;
    }

    /** @return list<string> the values, for the route's constraint */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
