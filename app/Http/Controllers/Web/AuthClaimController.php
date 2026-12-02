<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\IdentityProvider;
use App\Support\SignInDriver;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * GET /auth/battlenet/claim: the Battle.net sign-in again, for a player who wants their claims read now (a character made
 * since they signed in). It puts the claim in the session, so the callback ends on `/account/privacy` with the count.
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

        return $drivers->make($provider)->redirect();
    }
}
