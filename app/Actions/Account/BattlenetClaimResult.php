<?php

namespace App\Actions\Account;

/** What replacing a claim set ended with: how many characters the identity now claims. */
final readonly class BattlenetClaimResult
{
    public function __construct(public int $claimed) {}
}
