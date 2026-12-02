<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Support\ItemIcons;
use App\Support\Scene;
use App\Support\SceneArt;
use App\Support\SpellIcons;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Serves the game art that tools/scene-art wrote to the `maps` disk: a scene's, the item icons and the spell icons. Public art, so nothing to authorize. */
class SceneArtController extends Controller
{
    private const string ART_CACHE = 'public, max-age=31536000, immutable';

    private const string MODELS_CACHE = 'public, max-age=300';

    private const string BY_ITEM_CACHE = 'public, max-age=300';

    public function models(Scene $scene): StreamedResponse
    {
        return $this->send(SceneArt::models($scene), 'application/json', self::MODELS_CACHE);
    }

    /** The page's addresses carry `?v=` with the version of the art, so one address always holds the same bytes. */
    public function texture(Scene $scene, int $id): StreamedResponse
    {
        return $this->send(SceneArt::path($scene, "tex/{$id}.png"), 'image/png', self::ART_CACHE);
    }

    public function icon(Scene $scene, int $id): StreamedResponse
    {
        return $this->send(SceneArt::path($scene, "icons/{$id}.png"), 'image/png', self::ART_CACHE);
    }

    /** The icon file `tools/scene-art/items.mjs` wrote, named by the file id that `ItemIcons` puts in the address. */
    public function itemIcon(int $id): StreamedResponse
    {
        return $this->send(ItemIcons::path("icons/{$id}.png"), 'image/png', self::ART_CACHE);
    }

    /**
     * The same file as `itemIcon`, found by the item's id: for a client that knows the item and not the art's file id. Its
     * address holds no version, so a rebuilt art map must reach browsers and the edge within minutes, on a 404 too.
     */
    public function itemIconByItem(int $itemId): Response
    {
        $file = ItemIcons::fileFor($itemId);
        $path = $file === null ? null : ItemIcons::path("icons/{$file}.png");
        $disk = Storage::disk('maps');
        if ($path === null || ! $disk->exists($path)) {
            return response('', 404, ['Cache-Control' => self::BY_ITEM_CACHE]);
        }

        return $disk->response($path, headers: ['Content-Type' => 'image/png', 'Cache-Control' => self::BY_ITEM_CACHE]);
    }

    /** The icon file `tools/scene-art/spells.mjs` wrote, named by the file id that `SpellIcons` puts in the address. */
    public function spellIcon(int $id): StreamedResponse
    {
        return $this->send(SpellIcons::path("icons/{$id}.png"), 'image/png', self::ART_CACHE);
    }

    private function send(string $path, string $type, string $cache): StreamedResponse
    {
        $disk = Storage::disk('maps');
        abort_unless($disk->exists($path), 404);

        return $disk->response($path, headers: ['Content-Type' => $type, 'Cache-Control' => $cache]);
    }
}
