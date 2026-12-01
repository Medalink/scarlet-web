<?php

namespace App\Support\Atlas;

use Carbon\CarbonImmutable;

/** The position after the last row of an atlas page: an id, with the UTC day it was first recorded when the table is ordered by that day. */
final readonly class AtlasCursor
{
    public const string PATTERN = '/^(?:(\d{4}-\d{2}-\d{2})_)?(\d{1,9})$/';

    public function __construct(public int $id, public ?CarbonImmutable $day = null) {}

    public static function parse(?string $cursor): ?self
    {
        if ($cursor === null || preg_match(self::PATTERN, $cursor, $match) !== 1) {
            return null;
        }

        if ($match[1] === '') {
            return new self((int) $match[2]);
        }
        $day = CarbonImmutable::createFromFormat('!Y-m-d', $match[1], 'UTC');

        return $day instanceof CarbonImmutable ? new self((int) $match[2], $day) : null;
    }

    public function encode(): string
    {
        return ($this->day === null ? '' : $this->day->format('Y-m-d').'_').$this->id;
    }
}
