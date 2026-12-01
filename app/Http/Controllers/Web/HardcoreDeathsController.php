<?php

namespace App\Http\Controllers\Web;

use App\Actions\Public\HardcoreMemorial;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\HardcoreDeathsRequest;
use App\View\Pages\DangerCliffPage;
use App\View\Pages\HardcoreDeathsPage;
use App\View\Pages\HardcoreFallenPage;
use App\View\Pages\HardcoreOddsPage;
use Illuminate\Contracts\View\View;

/** The Hardcore memorial at /hardcore-deaths. Public. */
class HardcoreDeathsController extends Controller
{
    public function __invoke(HardcoreDeathsRequest $request, HardcoreMemorial $memorial): View
    {
        $class = $request->playerClass();
        $level = $request->level();
        $answer = $memorial->handle($class, $level);

        return view('pages.hardcore-deaths', [
            'class' => $class,
            'level' => $level,
            'classes' => DangerCliffPage::classes(),
            'cliff' => DangerCliffPage::data($answer['table']),
            'cliffEmpty' => DangerCliffPage::empty($class),
            'odds' => $level === null || $answer['odds'] === null || $answer['killers'] === null ? null : HardcoreOddsPage::data($class, $level, $answer['odds'], $answer['killers']),
            'fallen' => HardcoreFallenPage::cards($answer['fallen']),
            'notices' => HardcoreDeathsPage::data($answer['notices']),
        ]);
    }
}
