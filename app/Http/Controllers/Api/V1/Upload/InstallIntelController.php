<?php

namespace App\Http\Controllers\Api\V1\Upload;

use App\Actions\Earnings\ShowInstallMarket;
use App\Actions\Earnings\ShowInstallWorld;
use App\Http\Controllers\Controller;
use App\Http\Requests\Upload\MarketRequest;
use App\Http\Requests\Upload\WorldRequest;
use App\Support\ConditionalJson;
use Symfony\Component\HttpFoundation\Response;

class InstallIntelController extends Controller
{
    /** GET /api/v1/installs/me/market */
    public function market(MarketRequest $request, ShowInstallMarket $show): Response
    {
        return ConditionalJson::answer($request, $show->handle());
    }

    /** GET /api/v1/installs/me/world */
    public function world(WorldRequest $request, ShowInstallWorld $show): Response
    {
        return ConditionalJson::answer($request, $show->handle($request->brackets()));
    }
}
