<?php

namespace App\Events;

use App\Contracts\DiscordFact;
use App\Support\Discord\DiscordEvent;
use Illuminate\Foundation\Events\Dispatchable;

/** A character reached a level a webhook can announce (`DiscordEvent::LEVELS`). */
final readonly class LevelMilestoneReached implements DiscordFact
{
    use Dispatchable;

    public function __construct(
        public int $characterId,
        public int $level,
        public int $reachedAt,
        public int $sessionStart,
    ) {}

    public function characterId(): int
    {
        return $this->characterId;
    }

    public function event(): DiscordEvent
    {
        return DiscordEvent::Level;
    }

    public function key(): string
    {
        return DiscordEvent::Level->factKey($this->characterId, $this->level);
    }

    public function sessionStart(): int
    {
        return $this->sessionStart;
    }

    public function facts(): array
    {
        return ['level' => $this->level, 'at' => $this->reachedAt];
    }
}
