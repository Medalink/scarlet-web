<?php

namespace App\Support\Discord;

/** The outcome of one post and the status or wait that goes with it. Holds no part of the request. */
final readonly class SendResult
{
    public function __construct(
        public SendOutcome $outcome,
        public ?int $status = null,
        public int $retryAfter = 0,
    ) {}
}
