<?php

namespace App\Livewire\Account;

use App\Actions\Account\ShowSignInMethods;
use App\Livewire\Concerns\ActsForAccount;
use App\Models\IdentityProvider;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/** The Sign-in methods module of /account: Battle.net, linked or not. Nothing is unlinked. */
class SignInMethods extends Component
{
    use ActsForAccount;

    public function render(ShowSignInMethods $methods): View
    {
        $linked = [];
        foreach ($methods->handle($this->account()) as $identity) {
            $linked[$identity->provider->value] = $identity;
        }

        return view('livewire.account.sign-in-methods', ['linked' => $linked, 'providers' => IdentityProvider::REAL]);
    }
}
