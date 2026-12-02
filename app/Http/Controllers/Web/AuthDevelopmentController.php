<?php

namespace App\Http\Controllers\Web;

use App\Actions\Auth\SignIn;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\DevelopmentSignInRequest;
use App\Models\IdentityProvider;
use Illuminate\Http\RedirectResponse;

/**
 * POST /auth/development: signs in as the fixed development identity through the Action the callback uses. With
 * `as=battlenet` or `as=battlenet-2` it signs in, or links to the signed-in account, that fixed development Battle.net identity instead.
 */
class AuthDevelopmentController extends Controller
{
    public function __invoke(DevelopmentSignInRequest $request, SignIn $signIn, AuthCompletion $completion): RedirectResponse
    {
        $battlenet = $request->battlenetSubject();
        $provider = $battlenet === null ? IdentityProvider::Development : IdentityProvider::Battlenet;
        $subject = $battlenet ?? SignIn::DEVELOPMENT_SUBJECT;

        return $completion->finish($request, $provider, $signIn->handle($provider, $subject, $request->user()));
    }
}
