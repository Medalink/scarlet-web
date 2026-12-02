<?php

namespace App\Support\Battlenet;

/**
 * A section as it is stored: the fields the site keeps, and the names the body left out for `bnet_catalog`.
 *
 * @phpstan-type Name array{kind: CatalogKind, id: int, name: string}
 */
final readonly class Trimmed
{
    /**
     * @param  array<mixed>  $body
     * @param  list<Name>  $names
     */
    public function __construct(public array $body, public array $names = []) {}
}
