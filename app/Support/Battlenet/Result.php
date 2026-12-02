<?php

namespace App\Support\Battlenet;

/** What one request returned. `retryAfter` is in seconds and set only on a transient outcome; `contentType` only on a stored download. */
final readonly class Result
{
    /** @param  array<string, mixed>|null  $json */
    public function __construct(
        public Outcome $outcome,
        public ?array $json = null,
        public ?string $lastModified = null,
        public ?int $retryAfter = null,
        public ?string $contentType = null,
    ) {}

    public static function of(Outcome $outcome, ?int $retryAfter = null): self
    {
        return new self($outcome, retryAfter: $retryAfter);
    }
}
