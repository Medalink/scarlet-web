<?php

namespace App\Livewire\Concerns;

use Livewire\Attributes\On;

/**
 * Every component of the account page acts for the signed-in account and for nobody else. The account comes
 * from the session on each request; an id sent by the browser is checked against it by the Action that uses it.
 */
trait ActsForAccount
{
    use ResolvesAccount;

    /** Another component changed something this one shows; the call alone re-renders it. */
    #[On('account-changed')]
    public function refreshed(): void {}
}
