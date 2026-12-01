<?php

namespace App\Http\Controllers\Web;

use App\Actions\Public\HardcoreReplay;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\HardcoreReplayRequest;
use App\View\Pages\HardcoreReplayPage;
use Illuminate\Contracts\View\View;

/** The Death Replay of one public fallen hardcore character at /hardcore-deaths/{name}. Public; any other name is a 404. */
class HardcoreReplayController extends Controller
{
    public function __invoke(HardcoreReplayRequest $request, HardcoreReplay $replay): View
    {
        $answer = $replay->handle($request->name());
        abort_if($answer === null, 404);

        return view('pages.hardcore-replay', ['d' => HardcoreReplayPage::data($answer)]);
    }
}
