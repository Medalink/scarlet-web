<?php

namespace App\Events;

use App\Contracts\DiscordFact;
use App\Support\Discord\DiscordEvent;
use Illuminate\Foundation\Events\Dispatchable;

/** A character died under the Hardcore ruleset. */
final readonly class HardcoreCharacterDied implements DiscordFact
{
    use Dispatchable;

    public function __construct(
        public int $characterId,
        public int $diedAt,
        public ?int $level,
        public ?string $zone,
        public int $sessionStart,
    ) {}

    public function characterId(): int
    {
        return $this->characterId;
    }

    public function event(): DiscordEvent
    {
        return DiscordEvent::HardcoreDeath;
    }

    public function key(): string
    {
        return DiscordEvent::HardcoreDeath->factKey($this->characterId, $this->diedAt);
    }

    public function sessionStart(): int
    {
        return $this->sessionStart;
    }

    public function facts(): array
    {
        return ['at' => $this->diedAt, 'level' => $this->level, 'zone' => $this->zone];
    }
}
