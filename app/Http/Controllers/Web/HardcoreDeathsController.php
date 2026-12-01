<?php

namespace App\Http\Controllers\Web;

use App\Actions\Public\HardcoreMemorial;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\HardcoreDeathsRequest;
use App\View\Pages\DangerCliffPage;
use App\View\Pages\HardcoreDeathsPage;
use Illuminate\Contracts\View\View;

/** The Hardcore memorial at /hardcore-deaths. Public. */
class HardcoreDeathsController extends Controller
{
    public function __invoke(HardcoreDeathsRequest $request, HardcoreMemorial $memorial): View
    {
        $class = $request->playerClass();
        $answer = $memorial->handle($class);

        return view('pages.hardcore-deaths', [
            'class' => $class,
            'classes' => DangerCliffPage::classes(),
            'cliff' => DangerCliffPage::data($answer['table']),
            'cliffEmpty' => DangerCliffPage::empty($class),
            'notices' => HardcoreDeathsPage::data($answer['notices']),
        ]);
    }
}
