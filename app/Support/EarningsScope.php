<?php

namespace App\Support;

/** The characters and the first instant a read of the earnings page covers. */
final readonly class EarningsScope
{
    /** @param  list<int>  $characters */
    public function __construct(public array $characters, public ?string $since) {}

    /** @return array{chars: string, since: string|null} */
    public function bindings(): array
    {
        return ['chars' => '{'.implode(',', $this->characters).'}', 'since' => $this->since];
    }

    /** @return array{characters: list<int>, since: string|null} */
    public function inputs(): array
    {
        return ['characters' => $this->characters, 'since' => $this->since];
    }
}
