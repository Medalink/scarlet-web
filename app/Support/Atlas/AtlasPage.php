<?php

namespace App\Support\Atlas;

/** One page of an atlas table: its rows and the cursor of the next page, null on the last. */
final readonly class AtlasPage
{
    public const int SIZE = 25;

    /** @param  list<array<string, mixed>>  $rows */
    public function __construct(public array $rows, public ?AtlasCursor $next) {}
}
