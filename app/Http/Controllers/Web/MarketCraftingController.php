<?php

namespace App\Http\Controllers\Web;

use App\Actions\Account\OwnCharacterIds;
use App\Actions\Market\CraftingMatrix;
use App\Actions\Market\KnownRecipes;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\CraftingRequest;
use App\Http\Requests\Web\ScopeRequest;
use App\View\Pages\MarketCraftingPage;
use App\View\Pages\Trades;
use Illuminate\Http\Response;

/**
 * What each recipe makes after its reagents: output worth minus reagent cost. Public; with `?scope=mine` a signed-in
 * account sees only the recipes its characters have crafted, and that page is private.
 */
class MarketCraftingController extends Controller
{
    public function __invoke(CraftingRequest $request, CraftingMatrix $matrix, OwnCharacterIds $ownIds, KnownRecipes $known): Response
    {
        $sort = $request->craftingSort();
        $offset = $request->offset();
        $limit = $request->limit();
        $characters = $request->ownCharacters($ownIds);
        $own = $characters !== null;

        return response()->view('pages.market-crafting', [
            'd' => MarketCraftingPage::from($sort, $matrix->handle($sort, $offset, $limit, $own ? $known->handle($characters) : null), $offset, $limit, $own, $request->viewer() !== null),
            'trades' => Trades::market(Trades::CRAFTING),
            'own' => $own,
        ], 200, $own ? ['Cache-Control' => ScopeRequest::PRIVATE_CACHE] : []);
    }
}
