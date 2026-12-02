<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\IdentityProvider;
use App\Support\SignInDriver;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** GET /auth/{provider}/redirect: send the browser to Battle.net with a state check. Any other provider is a 404. */
class AuthRedirectController extends Controller
{
    public function __invoke(Request $request, IdentityProvider $provider, SignInDriver $drivers): Response
    {
        abort_unless($provider->isReal(), 404);
        abort_unless($provider->isConfigured(), 503, "{$provider->label()} sign-in is not set up on this server.");

        $request->session()->forget(AuthClaimController::INTENT);

        return $drivers->make($provider)->redirect();
    }
}
