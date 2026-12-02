<?php

namespace App\Support\Fights;

/** The span one instance key is read over: what a session touched of it, in epoch milliseconds, and its uploads with no fight yet. */
final readonly class FightWindow
{
    /** @param  list<FightUpload>  $uploads */
    public function __construct(
        public string $instanceKey,
        public int $fromMs,
        public int $untilMs,
        public array $uploads,
    ) {}
}
