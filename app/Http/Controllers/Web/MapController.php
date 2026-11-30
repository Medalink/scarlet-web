<?php

namespace App\Http\Controllers\Web;

use App\Actions\Account\OwnCharacterNames;
use App\Actions\Public\MapPlaces;
use App\Actions\Public\PersonalMapPage;
use App\Actions\Public\WorldMapPage;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\MapRequest;
use App\Http\Requests\Web\ScopeRequest;
use App\View\Pages\MapPage;
use App\View\Pages\PersonalMap;
use App\View\Pages\PlacesMap;
use Illuminate\Http\Response;

/**
 * The world map: heat from paths, deaths and creatures on the world, opened on a zone when the address names one. Public.
 * With `?character=` it is one character's trails, for every viewer who may see that character's page, and with
 * `?scope=mine` the trails of every character of the signed-in account, which with `tab` also ranks the account's
 * gathering places beside the map.
 */
class MapController extends Controller
{
    public function __invoke(MapRequest $request, WorldMapPage $page, PersonalMapPage $personal, OwnCharacterNames $ownNames, MapPlaces $places): Response
    {
        $viewer = $request->viewer();
        $ranked = $request->places();
        if ($viewer !== null && $ranked !== null) {
            $answer = $places->handle($viewer, $ranked);
            abort_if($answer === null, 404);

            return response()->view('pages.map', ['d' => PlacesMap::data($answer, $ranked)], 200, ['Cache-Control' => ScopeRequest::PRIVATE_CACHE]);
        }
        if ($request->own() || $request->character() !== null) {
            $answer = $personal->handle($request->own() ? null : $request->character(), $viewer);
            abort_if($answer === null, 404);

            return response()->view('pages.map', ['d' => PersonalMap::data($answer, $request->zone())], 200, $request->own() ? ['Cache-Control' => ScopeRequest::PRIVATE_CACHE] : []);
        }

        $answer = $page->handle($request->rulesetSlug(), $request->layer());
        abort_if($answer === null, 404);

        return response()->view('pages.map', ['d' => MapPage::data($answer, $request->zone(), $viewer === null ? null : $ownNames->handle($viewer))]);
    }
}
