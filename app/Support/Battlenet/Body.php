<?php

namespace App\Support\Battlenet;

/** The one way a parser reads a decoded API body: a value at a path of keys, or null when any step is missing. */
final class Body
{
    public static function at(mixed $node, string ...$path): mixed
    {
        foreach ($path as $key) {
            if (! is_array($node) || ! array_key_exists($key, $node)) {
                return null;
            }
            $node = $node[$key];
        }

        return $node;
    }
}
