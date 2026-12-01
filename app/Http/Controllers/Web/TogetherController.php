<?php

namespace App\Http\Controllers\Web;

use App\Actions\Account\TimeTogether;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\TogetherRequest;
use App\Models\Account;
use Illuminate\Contracts\View\View;

/** GET /account/together: the time one of the account's characters spent grouped with a named player. Private to the account. */
class TogetherController extends Controller
{
    public function __invoke(TogetherRequest $request, TimeTogether $together): View
    {
        $account = $request->user();
        abort_unless($account instanceof Account, 403);
        $own = $request->own($account);
        $who = $request->player();

        return view('account.together', ['character' => $own, 'who' => $who, 'together' => $together->handle($own, $who)]);
    }
}
