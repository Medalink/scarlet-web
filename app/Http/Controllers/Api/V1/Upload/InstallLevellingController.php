<?php

namespace App\Http\Controllers\Api\V1\Upload;

use App\Actions\Public\Character\ShowInstallLevelling;
use App\Http\Controllers\Controller;
use App\Http\Requests\Upload\LevellingRequest;
use App\Support\ConditionalJson;
use Symfony\Component\HttpFoundation\Response;

class InstallLevellingController extends Controller
{
    /** GET /api/v1/installs/me/levelling/{character} */
    public function show(LevellingRequest $request, ShowInstallLevelling $show): Response
    {
        return ConditionalJson::answer($request, json_encode($show->handle($request->install(), $request->character()), JSON_THROW_ON_ERROR));
    }
}
