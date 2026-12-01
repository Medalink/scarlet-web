<?php

namespace App\Events;

use App\Contracts\DiscordFact;
use App\Support\Discord\DiscordEvent;
use Illuminate\Foundation\Events\Dispatchable;

/** A character finished a dungeon faster than any of its earlier runs there that killed as many bosses. */
final readonly class DungeonBestSet implements DiscordFact
{
    use Dispatchable;

    public function __construct(
        public int $characterId,
        public int $instanceId,
        public ?string $dungeon,
        public int $startedAt,
        public int $seconds,
        public int $previousSeconds,
        public int $bosses,
        public int $deaths,
        public int $sessionStart,
    ) {}

    public function characterId(): int
    {
        return $this->characterId;
    }

    public function event(): DiscordEvent
    {
        return DiscordEvent::Dungeon;
    }

    public function key(): string
    {
        return DiscordEvent::Dungeon->factKey($this->characterId, $this->instanceId, $this->startedAt);
    }

    public function sessionStart(): int
    {
        return $this->sessionStart;
    }

    public function facts(): array
    {
        return [
            'dungeon' => $this->dungeon,
            'at' => $this->startedAt,
            'seconds' => $this->seconds,
            'previous' => $this->previousSeconds,
            'bosses' => $this->bosses,
            'deaths' => $this->deaths,
        ];
    }
}
