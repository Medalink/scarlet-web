<?php

namespace App\Support;

use App\Actions\Account\LinkState;
use App\Models\Account;
use App\Models\Identity;
use App\Models\IdentityProvider;
use App\Models\LinkCode;

/**
 * The one reading of a link code's row, shared by the check and the link. An install of another account can be linked
 * again only when that account holds no Battle.net sign-in: with Battle.net its player can sign in and keep it.
 */
final class LinkJudge
{
    public static function state(Account $account, ?LinkCode $link): LinkState
    {
        if ($link === null) {
            return LinkState::Unknown;
        }
        $owner = $link->install?->account_id;
        if ($owner === $account->id) {
            return LinkState::AlreadyYours;
        }
        if ($owner !== null && self::holdsBattlenet($owner)) {
            return LinkState::OtherAccount;
        }
        if ($link->used_at !== null) {
            return LinkState::Used;
        }

        return $link->expires_at->isPast() ? LinkState::Expired : LinkState::Ready;
    }

    public static function holdsBattlenet(int $accountId): bool
    {
        return Identity::query()->where('account_id', $accountId)->where('provider', IdentityProvider::Battlenet)->exists();
    }
}
