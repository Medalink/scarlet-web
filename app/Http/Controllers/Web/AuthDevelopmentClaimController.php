<?php

namespace App\Http\Controllers\Web;

use App\Actions\Account\ClaimBattlenetCharacters;
use App\Actions\Auth\SignIn;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\DevelopmentClaimRequest;
use App\Models\Account;
use App\Models\IdentityProvider;
use Illuminate\Http\JsonResponse;

/**
 * POST /auth/development/claim: claims the given characters for the signed-in account's development Battle.net identity, as the
 * callback does with Battle.net's list. Exists only where the development sign-in does.
 */
class AuthDevelopmentClaimController extends Controller
{
    public function __invoke(DevelopmentClaimRequest $request, ClaimBattlenetCharacters $claim): JsonResponse
    {
        $account = $request->user();
        abort_unless($account instanceof Account, 403);
        $identity = $account->identities()->where('provider', IdentityProvider::Battlenet)->whereIn('subject', SignIn::DEVELOPMENT_BATTLENET_SUBJECTS)->first();
        abort_if($identity === null, 403, 'The account has no development Battle.net identity.');

        return response()->json(['claimed' => $claim->handle($identity, $request->listed())->claimed]);
    }
}
