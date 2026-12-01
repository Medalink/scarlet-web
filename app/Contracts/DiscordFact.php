<?php

namespace App\Contracts;

use App\Support\Discord\DiscordEvent;

/** A milestone of one character that a webhook can be told about. */
interface DiscordFact
{
    public function characterId(): int;

    public function event(): DiscordEvent;

    /** The identity of the fact among its character's: the same fact found twice has the same key. */
    public function key(): string;

    /** The session the fact was found in; null when the fact belongs to no one session. */
    public function sessionStart(): ?int;

    /** @return array<string, int|string|null> what the post shows, as scalars a queued job can carry */
    public function facts(): array;
}
