<?php

namespace App\Http\Controllers\Web;

use App\Actions\Public\ShowFight;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\RecordRequest;
use App\View\Pages\FightPage;
use Illuminate\Contracts\View\View;

/** The page of one logged fight. Public. */
class FightController extends Controller
{
    public function __invoke(RecordRequest $request, ShowFight $show, int $id): View
    {
        $answer = $show->handle($id);
        abort_if($answer === null, 404);

        return view('pages.fight', ['d' => FightPage::from($answer)]);
    }
}
