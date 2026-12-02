<?php

namespace App\Http\Controllers\Web;

use App\Actions\Cards\CardAddress;
use App\Actions\Public\DungeonIndex;
use App\Actions\Public\DungeonPlaceLayers;
use App\Actions\Public\DungeonRecord;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\DungeonRequest;
use App\Http\Requests\Web\RecordRequest;
use App\Support\Card\CardKind;
use App\Support\DungeonMaps;
use App\View\Pages\DungeonPages;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;

/** The dungeons page, the page of one dungeon or raid, and the kill places its map draws. Public. */
class DungeonController extends Controller
{
    public function index(RecordRequest $request, DungeonIndex $index): View
    {
        $answer = $index->handle($request->rulesetSlug(), $request->serverFilter());
        abort_if($answer === null, 404);

        return view('pages.dungeons', ['d' => DungeonPages::index($answer)]);
    }

    public function show(DungeonRequest $request, DungeonRecord $record, CardAddress $card, int $instance): View
    {
        $answer = $record->handle($instance, $request->rulesetSlug(), $request->serverFilter(), $request->wingFilter(), true);
        abort_if($answer === null, 404);

        return view('pages.dungeon', ['d' => DungeonPages::show($answer), 'card' => $card->handle(CardKind::Dungeon, (string) $instance)]);
    }

    public function places(DungeonRequest $request, DungeonPlaceLayers $layers, int $instance): JsonResponse
    {
        abort_if(DungeonMaps::catalog() !== [] && DungeonMaps::instance($instance) === null, 404);
        $wing = $request->wingFilter();

        return response()->json($layers->handle($instance, $wing === DungeonRequest::ALL_WINGS ? null : $wing))->header('X-Robots-Tag', 'noindex');
    }
}
