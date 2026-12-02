<?php

namespace App\Livewire\Account;

use App\Actions\Account\SetClaimHidden;
use App\Actions\Account\ShowClaims;
use App\Livewire\Concerns\ActsForAccount;
use App\Models\IdentityProvider;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/** The characters the account claimed with Battle.net, each with its switch to hide the name from other players' pages. */
class Claims extends Component
{
    use ActsForAccount;

    public function setHidden(int $claim, bool $hidden, SetClaimHidden $set): void
    {
        $set->handle($this->account(), $claim, $hidden);
    }

    public function render(ShowClaims $claims): View
    {
        return view('livewire.account.claims', ['claims' => $claims->handle($this->account()), 'configured' => IdentityProvider::Battlenet->isConfigured()]);
    }
}
