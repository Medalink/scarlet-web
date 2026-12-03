<?php

namespace App\Support\Battlenet;

/**
 * The facts the site holds of one name, each from the first source of its order: `facts` by `Fact` value and `src`
 * naming the `FactSource` value each came from.
 */
final readonly class ResolvedCharacter
{
    /**
     * @param  array<string, mixed>  $facts
     * @param  array<string, string>  $src
     */
    public function __construct(public array $facts, public array $src) {}
}
