<?php

namespace App\Http\Controllers\Web;

use App\Actions\Account\ListAccountSessions;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\AccountSessionsRequest;
use App\Models\Account;
use Illuminate\Contracts\View\View as ViewContract;

/** GET /account/sessions: the account's runs as band cards, newest first, a page at a time. */
class AccountSessionsController extends Controller
{
    public function __invoke(AccountSessionsRequest $request, ListAccountSessions $sessions): ViewContract
    {
        $account = $request->user();
        abort_unless($account instanceof Account, 403);
        $character = $request->character($account);
        $before = $request->before();

        return view('account.sessions', ['character' => $character, 'before' => $before, 'page' => $sessions->handle($account, $character, $before)]);
    }
}
