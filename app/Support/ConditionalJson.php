<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * A kept JSON body as an answer an app can ask again for: the ETag is the hash of the body, and an `If-None-Match` that
 * names it, weak (`W/"…"`, as a proxy that compresses the body sends it back) or strong, is answered `304` with no body.
 */
final class ConditionalJson
{
    public static function answer(Request $request, string $body): Response
    {
        $response = new Response($body, Response::HTTP_OK, ['Content-Type' => 'application/json', 'Cache-Control' => 'private, no-cache']);
        $response->setEtag(md5($body));
        $response->isNotModified($request);

        return $response;
    }
}
