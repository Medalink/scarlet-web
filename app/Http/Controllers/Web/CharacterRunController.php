<?php

namespace App\Http\Controllers\Web;

use App\Actions\Runs\ShowRun;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\CharacterRequest;
use App\View\Pages\RunPage;
use Illuminate\Contracts\View\View;

/**
 * The page of one dungeon or raid run of a character, at the second its first piece began. Visible exactly when the character's page is:
 * public, or the viewer's own; any other viewer gets a 404, and `?as=visitor` shows the owner what a visitor sees.
 */
class CharacterRunController extends Controller
{
    public function __invoke(CharacterRequest $request, ShowRun $show, string $name, int $at): View
    {
        $answer = $show->handle($name, $at, $request->asVisitor() ? null : $request->viewerAccountId());
        abort_if($answer === null, 404);

        return view('pages.run', ['d' => RunPage::data($answer)]);
    }
}
