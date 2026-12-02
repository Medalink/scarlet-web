<?php

namespace App\Actions\Account;

use App\Models\Account;
use App\Models\CharacterClaim;
use Illuminate\Auth\Access\AuthorizationException;

/** Hides a claimed name from other players' pages, or shows it again (docs/DESIGN.md, Claims with Battle.net, Hidden). */
class SetClaimHidden
{
    /** @throws AuthorizationException when the claim is not on one of the account's Battle.net identities */
    public function handle(Account $account, int $claimId, bool $hidden): void
    {
        $claim = CharacterClaim::query()->whereKey($claimId)->whereHas('identity', fn ($identities) => $identities->where('account_id', $account->id))->first();
        if ($claim === null) {
            throw new AuthorizationException('That claim is not yours.');
        }

        $claim->update(['hidden' => $hidden]);
    }
}
