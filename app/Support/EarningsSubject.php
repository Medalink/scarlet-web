<?php

namespace App\Support;

/** Whose gathering an earnings read covers: the account's characters by id, the one chosen (or null for all of them) and the read's scope. */
final readonly class EarningsSubject
{
    /** @param  array<int, string>  $own  the account's character names by id, in name order */
    public function __construct(public array $own, public ?int $chosen, public EarningsScope $scope) {}

    /** The chosen character's name, null when the read covers every character. */
    public function character(): ?string
    {
        return $this->chosen === null ? null : $this->own[$this->chosen];
    }
}
