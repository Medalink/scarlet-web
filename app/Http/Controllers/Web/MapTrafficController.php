<?php

namespace App\Http\Controllers\Web;

use App\Actions\Public\WorldTraffic;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\MapTrafficRequest;
use Illuminate\Http\JsonResponse;

/**
 * The play of the last 24 whole hours the world map's timelapse draws, as the page's own address, cached like a page and
 * kept out of search results.
 */
class MapTrafficController extends Controller
{
    public function __invoke(MapTrafficRequest $request, WorldTraffic $traffic): JsonResponse
    {
        $answer = $traffic->handle($request->rulesetSlug());
        abort_if($answer === null, 404);

        return response()->json(['data' => $answer])->header('X-Robots-Tag', 'noindex');
    }
}
