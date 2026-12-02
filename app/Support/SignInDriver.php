<?php

namespace App\Support;

use App\Models\IdentityProvider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;

/**
 * The Socialite driver of one provider, set up the same way for the redirect and for the callback: the
 * `openid` scope only (a Battle.net claim adds `wow.profile`), so the provider returns no email, name or picture, and PKCE where the provider
 * documents it (Google; Battle.net's metadata lists no code challenge method).
 */
class SignInDriver
{
    /**
     * The scopes of a Battle.net claim: the character list, besides `openid`. One space-separated value, since the driver joins
     * a list with `+`, which the query string would send as `%2B` and not as a space.
     */
    public const string BATTLENET_CLAIM_SCOPE = 'openid wow.profile';

    /** @param  list<string>  $scopes  `openid` only unless a claim asks for more */
    public function make(IdentityProvider $provider, array $scopes = ['openid']): AbstractProvider
    {
        $driver = Socialite::driver($provider->value);
        assert($driver instanceof AbstractProvider);
        $driver->setScopes($scopes);

        return $provider === IdentityProvider::Google ? $driver->enablePKCE() : $driver;
    }
}
