<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * A place in the upload history: the minute and character of one upload. `$newer` reads the uploads after it,
 * otherwise the ones before it.
 */
final readonly class UploadCursor
{
    public const string PATTERN = '/^(\d{1,12})-(\d{1,18})$/';

    public function __construct(public Carbon $minute, public int $character, public bool $newer = false) {}

    public static function parse(?string $token, bool $newer): ?self
    {
        if ($token === null || preg_match(self::PATTERN, $token, $found) !== 1) {
            return null;
        }

        return new self(Carbon::createFromTimestampUTC((int) $found[1]), (int) $found[2], $newer);
    }

    public function query(): string
    {
        return ($this->newer ? 'after=' : 'before=').$this->minute->getTimestamp().'-'.$this->character;
    }
}
