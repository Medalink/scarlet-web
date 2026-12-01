<?php

namespace App\Support\Card;

/** How a face makes the version of a card from the few cheap values it reads. */
final class CardStamp
{
    /** The seconds the continuous aggregates are refreshed every. */
    private const int REFRESH_SECONDS = 900;

    public static function of(mixed ...$parts): string
    {
        return substr(md5(json_encode($parts) ?: ''), 0, 12);
    }

    /** The refresh interval of the aggregates a card draws on, as a number that changes once in each: such a card is drawn again at most once an interval, never to read its own figures to learn whether they moved. */
    public static function refresh(): int
    {
        return intdiv(time(), self::REFRESH_SECONDS);
    }
}
