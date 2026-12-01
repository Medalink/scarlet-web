<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * A kept JSON body as an answer an app can ask again for: the ETag is the hash of the body, and an `If-None-Match` that
 * names it is answered `304` with no body.
 */
final class ConditionalJson
{
    public static function answer(Request $request, string $body): Response
    {
        $etag = '"'.md5($body).'"';
        $headers = ['ETag' => $etag, 'Cache-Control' => 'private, no-cache'];
        if ($request->headers->get('If-None-Match') === $etag) {
            return new Response('', Response::HTTP_NOT_MODIFIED, $headers);
        }

        return new Response($body, Response::HTTP_OK, $headers + ['Content-Type' => 'application/json']);
    }
}
