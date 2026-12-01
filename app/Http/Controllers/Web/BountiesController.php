<?php

namespace App\Http\Controllers\Web;

use App\Actions\Public\ListBounties;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\BountiesRequest;
use App\View\Pages\BountiesPage;
use Illuminate\Contracts\View\View;

/** GET /bounties: what the database still lacks, by tab. Public and the same for every viewer. */
class BountiesController extends Controller
{
    public function __invoke(BountiesRequest $request, ListBounties $bounties): View
    {
        $view = $request->view();

        return view('pages.bounties', ['d' => BountiesPage::data($view, $request->offset(), $bounties->handle($view, $request->offset()))]);
    }
}
