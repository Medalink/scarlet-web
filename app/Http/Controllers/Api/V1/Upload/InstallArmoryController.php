<?php

namespace App\Http\Controllers\Api\V1\Upload;

use App\Actions\Battlenet\ShowInstallArmory;
use App\Http\Controllers\Controller;
use App\Http\Requests\Upload\ArmoryRequest;
use App\Support\ConditionalJson;
use Symfony\Component\HttpFoundation\Response;

class InstallArmoryController extends Controller
{
    /** GET /api/v1/installs/me/armory */
    public function show(ArmoryRequest $request, ShowInstallArmory $show): Response
    {
        $answer = $show->handle($request->install(), $request->header('If-None-Match'));

        return ConditionalJson::tagged($answer->body, $answer->revision);
    }
}
