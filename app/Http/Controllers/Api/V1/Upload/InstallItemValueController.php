<?php

namespace App\Http\Controllers\Api\V1\Upload;

use App\Actions\Earnings\ItemMarketDays;
use App\Actions\Earnings\ShowInstallItemValueDays;
use App\Actions\Earnings\ShowInstallItemValues;
use App\Http\Controllers\Controller;
use App\Http\Requests\Upload\ItemValueDaysRequest;
use App\Http\Requests\Upload\ItemValueRangeRequest;
use App\Http\Requests\Upload\ItemValuesRequest;
use Illuminate\Http\JsonResponse;

class InstallItemValueController extends Controller
{
    /** GET /api/v1/installs/me/item-values */
    public function index(ItemValuesRequest $request, ShowInstallItemValues $show): JsonResponse
    {
        return response()->json($show->handle($request->ids()));
    }

    /** GET /api/v1/installs/me/item-values/days */
    public function range(ItemValueRangeRequest $request, ShowInstallItemValueDays $show): JsonResponse
    {
        return response()->json($show->handle($request->ids(), $request->from()));
    }

    /** GET /api/v1/installs/me/item-values/{item}/days */
    public function days(ItemValueDaysRequest $request, ItemMarketDays $days): JsonResponse
    {
        return response()->json(['item_id' => $request->item(), 'days' => $days->handle($request->item())['days']]);
    }
}
