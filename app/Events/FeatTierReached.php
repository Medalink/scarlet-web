<?php

namespace App\Events;

use App\Contracts\DiscordFact;
use App\Support\Discord\DiscordEvent;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A character's feat reached a tier a webhook can announce (`DiscordEvent::FEAT_TIERS`). The session is the oldest one
 * decoded since the last count, and its start is the fact's time: the tier may have been earned in it or later.
 */
final readonly class FeatTierReached implements DiscordFact
{
    use Dispatchable;

    public function __construct(
        public int $characterId,
        public string $feat,
        public int $tier,
        public int $sessionStart,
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

    public function sessionStart(): int
    {
        return $this->sessionStart;
    }

    public function facts(): array
    {
        return ['feat' => $this->feat, 'tier' => $this->tier, 'at' => $this->sessionStart];
    }
}
