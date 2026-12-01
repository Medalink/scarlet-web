<?php

namespace App\Http\Controllers\Web;

use App\Actions\Cards\ShowCard;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\CardRequest;
use App\Support\Card\CardKind;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The preview card of a page, drawn for a signed-out visitor. An address at the entity's current stamp never changes
 * what it shows, so a browser keeps it for a week while a shared cache keeps it for as long as the pages are (a
 * character who goes private is not served longer than their page is). Any other stamp is answered with the current
 * card for a minute.
 */
class CardController extends Controller
{
    private const int BROWSER_SECONDS = 604800;

    public function __invoke(CardRequest $request, ShowCard $show, string $kind, string $key): BinaryFileResponse
    {
        $card = $show->handle(CardKind::from($kind), $key);
        abort_if($card === null, 404);
        $edge = (int) config('scarlet.edge.page_seconds');
        $current = $request->stamp() === $card['stamp'];

        return response()->file($card['path'], [
            'Content-Type' => 'image/png',
            'Cache-Control' => $current ? 'public, max-age='.self::BROWSER_SECONDS.', s-maxage='.$edge : 'public, max-age='.$edge,
        ]);
    }
}
