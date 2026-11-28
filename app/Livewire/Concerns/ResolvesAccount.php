<?php

namespace App\Livewire\Concerns;

use App\Models\Account;

/** The signed-in account of the request, for a component that acts for it and for nobody else. */
trait ResolvesAccount
{
    protected function account(): Account
    {
        $account = request()->user();

        return $account instanceof Account ? $account : abort(403);
    }
}
