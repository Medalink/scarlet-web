<?php

namespace App\Http\Controllers\Web;

use App\Actions\Market\CraftingMatrix;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\CraftingRequest;
use App\View\Pages\MarketCraftingPage;
use App\View\Pages\Trades;
use Illuminate\Contracts\View\View;

/** What each recipe makes after its reagents: output worth minus reagent cost. Public. */
class MarketCraftingController extends Controller
{
    public function __invoke(CraftingRequest $request, CraftingMatrix $matrix): View
    {
        $sort = $request->craftingSort();
        $offset = $request->offset();
        $limit = $request->limit();

        return view('pages.market-crafting', [
            'd' => MarketCraftingPage::from($sort, $matrix->handle($sort, $offset, $limit), $offset, $limit),
            'trades' => Trades::market(Trades::CRAFTING),
        ]);
    }
}
