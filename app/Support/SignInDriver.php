<?php

namespace App\Support;

use App\Models\IdentityProvider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;

/**
 * The Socialite driver of one provider, set up the same way for the redirect and for the callback: `openid`, plus
 * `wow.profile` for Battle.net so every sign-in can claim the account's characters, and nothing that returns an email, a
 * name or a picture. No PKCE: Battle.net's metadata lists no code challenge method.
 */
class SignInDriver
{
    /**
     * The scopes of a Battle.net sign-in: the character list, besides `openid`. One space-separated value, since the driver
     * joins a list with `+`, which the query string would send as `%2B` and not as a space.
     */
    public const string BATTLENET_SCOPE = 'openid wow.profile';

    public function make(IdentityProvider $provider): AbstractProvider
    {
        $driver = Socialite::driver($provider->value);
        assert($driver instanceof AbstractProvider);

        return $driver->setScopes([$provider === IdentityProvider::Battlenet ? self::BATTLENET_SCOPE : 'openid']);
    }
}
