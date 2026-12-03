<?php

namespace App\Support;

/** An `If-None-Match` header against the tag of an answer: one tag, a list of them or `*`, each strong or weak (`W/"…"`, as a proxy that compresses the body sends it back). */
final class EntityTag
{
    public static function matches(?string $header, string $tag): bool
    {
        if ($header === null || trim($header) === '') {
            return false;
        }
        foreach (explode(',', $header) as $candidate) {
            $candidate = trim($candidate);
            if ($candidate === '*' || preg_replace('/^W\//', '', $candidate) === '"'.$tag.'"') {
                return true;
            }
        }

        return false;
    }
}
