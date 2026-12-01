<?php

namespace App\Http\Requests\Web;

/** GET /compare: two character names (`a`, `b`) or two class slugs (`class_a`, `class_b`), and the ruleset and server of a class comparison. A value that is not text is a name nobody has. */
class CompareRequest extends ScopeRequest
{
    private const int MAX_NAME = 64;

    public function name(string $key): string
    {
        $value = $this->query($key);

        return is_string($value) && mb_strlen($value) <= self::MAX_NAME ? trim($value) : '';
    }

    public function byClass(): bool
    {
        return $this->query('class_a') !== null || $this->query('class_b') !== null;
    }
}
