<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Support\Battlenet\Render;
use App\Support\LearnedItemIcons;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Serves the copies of Blizzard's character renders that the Battle.net jobs stored. Public art, so nothing to authorize. */
class RenderController extends Controller
{
    /** The name is the sha1 of the address the copy was read from, so one address always holds the same bytes. */
    public function show(string $file): StreamedResponse
    {
        $disk = Storage::disk('renders');
        $path = Render::path($file);
        abort_unless($disk->exists($path), 404);

        return $disk->response($path, headers: [
            'Content-Type' => str_ends_with($file, '.png') ? 'image/png' : 'image/jpeg',
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** The icon of an item the art map lacks, stored once from Blizzard's item media; the name is its icon file id, which always holds the same bytes. */
    public function icon(int $file, string $extension): StreamedResponse
    {
        $disk = Storage::disk('renders');
        $path = LearnedItemIcons::path($file, $extension);
        abort_unless($disk->exists($path), 404);

        return $disk->response($path, headers: [
            'Content-Type' => $extension === 'png' ? 'image/png' : 'image/jpeg',
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
