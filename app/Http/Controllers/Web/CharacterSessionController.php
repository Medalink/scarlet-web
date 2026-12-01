<?php

namespace App\Http\Controllers\Web;

use App\Actions\Cards\CardAddress;
use App\Actions\Sessions\ShowSession;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\CharacterRequest;
use App\Support\Card\CardKind;
use App\View\Pages\SessionPage;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/**
 * The page of one session of a character: a run, which the app shows as one session, at the address of its first piece. A piece inside a run redirects to that address.
 * Public when its owner made the character public and kept the session pages on; any other viewer gets a 404, and `?as=visitor` shows the owner what a visitor sees.
 */
class CharacterSessionController extends Controller
{
    public function __invoke(CharacterRequest $request, ShowSession $show, CardAddress $card, string $name, int $start): View|RedirectResponse
    {
        $answer = $show->handle($name, $start, $request->asVisitor() ? null : $request->viewerAccountId());
        abort_if($answer === null, 404);
        if ($answer['recap']['start'] !== $start) {
            $query = $request->getQueryString();

            return redirect($answer['recap']['links']['page'].($query === null ? '' : '?'.$query));
        }

        return view('pages.session', ['d' => SessionPage::data($answer), 'card' => $card->handle(CardKind::Session, $start.'-'.$answer['character']->name)]);
    }
}
