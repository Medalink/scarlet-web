<?php

namespace App\Http\Controllers\Web;

use App\Actions\Account\ChooseScope;
use App\Actions\Earnings\ProfessionEarnings;
use App\Actions\Public\ListRulesets;
use App\Actions\Public\ResolveScope;
use App\Actions\Rollups\Professions;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\ProfessionEarningsRequest;
use App\View\Pages\Filters;
use App\View\Pages\ProfessionsIndex;
use App\View\Pages\Trades;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Response;

/** The professions with a page, side by side. Public; with `?scope=mine` a signed-in player's own earnings. */
class ProfessionsController extends Controller
{
    public function __invoke(ProfessionEarningsRequest $request, ResolveScope $scopes, Professions $professions, ListRulesets $rulesets, ChooseScope $chooseScope, ProfessionEarnings $earnings, ProfessionEarningsController $mine): View|Response
    {
        if ($request->choice() === 'mine') {
            return $mine($request, $earnings, $chooseScope);
        }
        $scope = $scopes->handle($request->rulesetSlug(), $request->serverFilter());
        abort_if($scope === null, 404);

        return view('pages.professions', [
            'd' => ProfessionsIndex::data($professions->handle($scope->ids), ''),
            'market' => Trades::market(''),
            'scope' => $chooseScope->handle($request->viewer(), 'everyone', null, false, []),
            'filters' => Filters::onPage($scope, $rulesets->handle(), '/professions', []),
        ]);
    }
}
