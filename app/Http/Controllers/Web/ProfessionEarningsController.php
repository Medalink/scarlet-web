<?php

namespace App\Http\Controllers\Web;

use App\Actions\Account\ChooseScope;
use App\Actions\Earnings\ProfessionEarnings;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\ProfessionEarningsRequest;
use App\Http\Requests\Web\ScopeRequest;
use App\View\Pages\EarningsPage;
use Illuminate\Http\Response;

/** `/professions?scope=mine`: what the signed-in player's gathering and crafting earned. Private to the account. */
class ProfessionEarningsController extends Controller
{
    public function __invoke(ProfessionEarningsRequest $request, ProfessionEarnings $earnings, ChooseScope $chooseScope): Response
    {
        $query = $request->earnings();
        $answer = $earnings->handle($request->account(), $query);
        abort_if($answer === null, 404);

        return response()->view('pages.professions-mine', [
            'd' => EarningsPage::data($answer, $query),
            'scope' => $chooseScope->handle($request->account(), 'mine', null, true, []),
        ], 200, ['Cache-Control' => ScopeRequest::PRIVATE_CACHE]);
    }
}
