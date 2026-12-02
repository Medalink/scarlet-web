<?php

namespace App\Actions\Account;

use App\Models\Account;
use App\Models\CharacterClaim;
use Illuminate\Support\Collection;

class ShowClaims
{
    /**
     * The characters the account claimed with Battle.net, by name.
     *
     * @return Collection<int, CharacterClaim>
     */
    public function handle(Account $account): Collection
    {
        return CharacterClaim::query()->whereHas('identity', fn ($identities) => $identities->where('account_id', $account->id))
            ->orderBy('name')->get(['id', 'name', 'hidden']);
    }
}
