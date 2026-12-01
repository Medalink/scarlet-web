<?php

namespace App\Events;

use App\Contracts\DiscordFact;
use App\Support\Discord\DiscordEvent;
use Illuminate\Foundation\Events\Dispatchable;

/** A character's feat reached a tier a webhook can announce (`DiscordEvent::FEAT_TIERS`). */
final readonly class FeatTierReached implements DiscordFact
{
    use Dispatchable;

    public function __construct(
        public int $characterId,
        public string $feat,
        public int $tier,
        public ?int $sessionStart,
        public int $reachedAt,
    ) {}

    public function characterId(): int
    {
        return $this->characterId;
    }

    public function event(): DiscordEvent
    {
        return DiscordEvent::Feat;
    }

    public function key(): string
    {
        return DiscordEvent::Feat->factKey($this->characterId, $this->feat, $this->tier);
    }

    public function sessionStart(): ?int
    {
        return $this->sessionStart;
    }

    public function facts(): array
    {
        return ['feat' => $this->feat, 'tier' => $this->tier, 'at' => $this->reachedAt];
    }
}
