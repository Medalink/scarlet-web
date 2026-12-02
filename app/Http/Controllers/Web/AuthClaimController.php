<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\IdentityProvider;
use App\Support\SignInDriver;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * GET /auth/battlenet/claim: put the claim in the session and send the browser to Battle.net with `openid wow.profile` and a
 * state. The answer comes back through the same callback as a sign-in, which reads the session's claim.
 */
class AuthClaimController extends Controller
{
    /** The session key that tells the callback the sign-in it receives is a claim. */
    public const string INTENT = 'battlenet.claim';

    public function __invoke(Request $request, SignInDriver $drivers): Response
    {
        $provider = IdentityProvider::Battlenet;
        abort_unless($provider->isConfigured(), 503, "{$provider->label()} sign-in is not set up on this server.");

        $request->session()->put(self::INTENT, true);

        return $drivers->make($provider, [SignInDriver::BATTLENET_CLAIM_SCOPE])->redirect();
    }
}
