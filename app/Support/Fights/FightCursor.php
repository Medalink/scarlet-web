<?php

namespace App\Support\Fights;

use Illuminate\Support\Carbon;

/**
 * A place in a player's fights: the start and id of one fight. `$newer` reads the fights after it, otherwise the ones
 * before it.
 */
final readonly class FightCursor
{
    public const string PATTERN = '/^(\d{1,15})-(\d{1,18})$/';

    public function __construct(public Carbon $start, public int $fight, public bool $newer = false) {}

    public static function parse(?string $token, bool $newer): ?self
    {
        if ($token === null || preg_match(self::PATTERN, $token, $found) !== 1) {
            return null;
        }

        return new self(Carbon::createFromTimestampMsUTC((int) $found[1]), (int) $found[2], $newer);
    }

    public function query(): string
    {
        return ($this->newer ? 'after=' : 'before=').$this->start->getTimestampMs().'-'.$this->fight;
    }
}
