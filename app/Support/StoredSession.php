<?php

namespace App\Support;

/**
 * What a decode reads of the session row it is about to replace: the span of the session in epoch seconds, whether its
 * names were counted and where its fact rows are.
 */
final readonly class StoredSession
{
    /** @param  array{from: int, until: int}  $range */
    public function __construct(
        public array $range,
        public bool $namesCounted,
        public FactSpans $spans,
    ) {}
}
