<?php

namespace App\Http\Controllers\Web;

use App\Actions\Market\FarmingBoard;
use App\Actions\Public\ListRulesets;
use App\Actions\Public\ResolveScope;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\FarmingRequest;
use App\View\Pages\FarmingPage;
use App\View\Pages\Trades;
use Illuminate\Contracts\View\View;

/** Where to farm: sources ranked by the gold an hour players' solo loot made. Public. */
class FarmingController extends Controller
{
    public function __invoke(FarmingRequest $request, ResolveScope $scopes, ListRulesets $rulesets, FarmingBoard $board): View
    {
        $scope = $scopes->handle($request->rulesetSlug(), $request->serverFilter());
        abort_if($scope === null, 404);
        $filter = $request->farming($scope);
        $offset = $request->offset();
        $limit = $request->limit();

        return view('pages.market-farming', [
            'd' => FarmingPage::from($filter, $board->handle($filter, $offset, $limit), $rulesets->handle(), $offset, $limit),
            'trades' => Trades::market(Trades::FARMING),
        ]);
    }
}
