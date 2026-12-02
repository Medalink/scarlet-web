<?php

namespace App\Http\Controllers\Web;

use App\Actions\Account\ClaimWithBattlenet;
use App\Actions\Auth\SignIn;
use App\Actions\Auth\SignInOutcome;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\OAuthCallbackRequest;
use App\Models\IdentityProvider;
use App\Support\SignInDriver;
use App\View\Format;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Http\RedirectResponse;
use Laravel\Socialite\Two\InvalidStateException;

/**
 * GET /auth/{provider}/callback: check the state, trade the code for the provider's answer and hand the provider, the
 * subject id and, for Battle.net, the BattleTag to the sign-in Action. When the session holds a Battle.net claim
 * (`AuthClaimController`), the token reads the account's characters once and the claim Action stores them; the token
 * is never kept.
 */
class AuthCallbackController extends Controller
{
    private const string NOT_LISTED = 'Battle.net did not list any WoW Forever characters.';

    public function __invoke(OAuthCallbackRequest $request, IdentityProvider $provider, SignInDriver $drivers, SignIn $signIn, ClaimWithBattlenet $claims, AuthCompletion $completion): RedirectResponse
    {
        abort_unless($provider->isOAuth() && $provider->isConfigured(), 404);

        $claiming = $request->session()->pull(AuthClaimController::INTENT) === true && $provider === IdentityProvider::Battlenet;

        if ($request->filled('error') || ! $request->filled('code')) {
            return redirect('/login')->with('notice', "{$provider->label()} sign-in was cancelled.");
        }

        try {
            $user = $drivers->make($provider)->user();
        } catch (InvalidStateException|GuzzleException) {
            return redirect('/login')->with('notice', "{$provider->label()} sign-in failed. Try again.");
        }

        $result = $signIn->handle($provider, (string) $user->getId(), $request->user(), $provider === IdentityProvider::Battlenet ? $user->getNickname() : null);
        if (! $claiming || $result->outcome !== SignInOutcome::Linked || $result->identity === null) {
            return $completion->finish($request, $provider, $result);
        }

        $claimed = $claims->handle($result->identity, (string) ($user->token ?? ''));
        if ($claimed === null || $claimed->claimed === 0) {
            return redirect('/account/privacy')->with('notice', self::NOT_LISTED);
        }

        return redirect('/account/privacy')->with('notice', 'Claimed '.Format::count($claimed->claimed, 'character').' with Battle.net.');
    }
}
