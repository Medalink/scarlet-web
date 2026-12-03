<?php

namespace App\Http\Controllers\Web;

use App\Actions\Public\ShowGuild;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\GuildRequest;
use App\View\Pages\GuildPage;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

/** The page of a Battle.net guild: its roster by class and by member. Public. */
class GuildController extends Controller
{
    public function __invoke(GuildRequest $request, ShowGuild $show, string $slug): View|RedirectResponse
    {
        $answer = $show->handle($slug, $request->sort(), $request->descending(), $request->class(), $request->page());
        abort_if($answer === null, 404);
        if ($answer['guild']['segment'] !== $slug) {
            $query = $request->getQueryString();

            return redirect(route('guilds.show', ['slug' => $answer['guild']['segment']], false).($query === null ? '' : '?'.$query), Response::HTTP_MOVED_PERMANENTLY);
        }

        return view('pages.guild', ['d' => GuildPage::from($answer, $request->sort(), $request->descending(), $request->class())]);
    }
}
