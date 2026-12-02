<?php

namespace App\Http\Controllers\Web;

use App\Actions\Account\BattlenetClaimResult;
use App\Actions\Account\ClaimWithBattlenet;
use App\Actions\Auth\SignIn;
use App\Actions\Auth\SignInOutcome;
use App\Actions\Auth\SignInResult;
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
 * subject id and, for Battle.net, the BattleTag to the sign-in Action. A Battle.net sign-in or link then claims the
 * account's characters: the token reads the list once and the claim Action stores it; the token is never kept. A read
 * that fails changes no claim and still signs in. When the session holds a claim (`AuthClaimController`), the callback
 * ends on `/account/privacy` with the count.
 */
class AuthCallbackController extends Controller
{
    private const string NOT_LISTED = 'Battle.net did not list any WoW Forever characters.';

    public function __invoke(OAuthCallbackRequest $request, IdentityProvider $provider, SignInDriver $drivers, SignIn $signIn, ClaimWithBattlenet $claims, AuthCompletion $completion): RedirectResponse
    {
        abort_unless($provider->isConfigured(), 404);

        $claiming = $request->session()->pull(AuthClaimController::INTENT) === true;

        if ($request->filled('error') || ! $request->filled('code')) {
            return redirect('/login')->with('notice', "{$provider->label()} sign-in was cancelled.");
        }

        try {
            $user = $drivers->make($provider)->user();
        } catch (InvalidStateException|GuzzleException) {
            return redirect('/login')->with('notice', "{$provider->label()} sign-in failed. Try again.");
        }

        $battlenet = $provider === IdentityProvider::Battlenet;
        $result = $signIn->handle($provider, (string) $user->getId(), $request->user(), $battlenet ? $user->getNickname() : null);
        $claimed = $battlenet ? $this->claim($claims, $result, (string) ($user->token ?? '')) : null;
        if (! $claiming || $result->outcome !== SignInOutcome::Linked) {
            return $completion->finish($request, $provider, $result);
        }
        if ($claimed === null || $claimed->claimed === 0) {
            return redirect('/account/privacy')->with('notice', self::NOT_LISTED);
        }

        return redirect('/account/privacy')->with('notice', 'Claimed '.Format::count($claimed->claimed, 'character').' with Battle.net.');
    }

    private function claim(ClaimWithBattlenet $claims, SignInResult $result, string $token): ?BattlenetClaimResult
    {
        return $result->identity === null || $token === '' ? null : $claims->handle($result->identity, $token);
    }
}
