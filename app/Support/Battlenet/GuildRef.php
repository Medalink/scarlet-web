<?php

namespace App\Support\Battlenet;

/** The guild a character's profile names: all three fields, or the profile names no guild. */
final readonly class GuildRef
{
    public function __construct(public int $id, public string $slug, public string $name) {}
}
