<?php

namespace App\Actions\Auth;

use App\Models\Account;
use App\Models\Identity;

/** The account a sign-in ended with and what happened; `identity` is the identity it signed in or linked, and null for every other outcome. */
final readonly class SignInResult
{
    public function __construct(public ?Account $account, public SignInOutcome $outcome, public ?Identity $identity = null) {}
}
