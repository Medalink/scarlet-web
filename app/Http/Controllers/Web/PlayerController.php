<?php

namespace App\Http\Controllers\Web;

use App\Actions\Public\ShowPlayer;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\PlayerRequest;
use App\View\Pages\PlayerPage;
use Illuminate\Contracts\View\View;

/** The page of a player seen in a combat log: their fights, latest gear, talents and stats. Public. */
class PlayerController extends Controller
{
    public function __invoke(PlayerRequest $request, ShowPlayer $show, string $name): View
    {
        $answer = $show->handle($name, $request->cursor());
        abort_if($answer === null, 404);

        return view('pages.player', ['d' => PlayerPage::from($answer)]);
    }
}
