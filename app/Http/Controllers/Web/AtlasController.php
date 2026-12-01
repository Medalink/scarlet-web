<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Web\AtlasRequest;
use App\Support\Atlas\AtlasView;
use Illuminate\Contracts\View\View;

/** GET /atlas: the newest recorded items, creatures or quests, 25 to a page. Public and the same for every viewer. */
class AtlasController extends Controller
{
    public function __invoke(AtlasRequest $request): View
    {
        $view = $request->view();
        $page = resolve($view->reader())->handle($request->cursor());

        return view('pages.atlas', [
            'view' => $view,
            'tabs' => array_map(fn (AtlasView $tab): array => ['label' => $tab->label(), 'href' => '/atlas'.($tab->query() === [] ? '' : '?'.http_build_query($tab->query())), 'on' => $tab === $view], AtlasView::cases()),
            'columns' => $view->columns(),
            'rows' => $view->rows($page->rows),
            'next' => $page->next === null ? null : '/atlas?'.http_build_query($view->query($page->next)),
        ]);
    }
}
