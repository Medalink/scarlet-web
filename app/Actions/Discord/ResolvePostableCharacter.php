<?php

namespace App\Actions\Discord;

use App\Models\Character;
use App\Support\Discord\DiscordEvent;
use App\Support\Feat;

class ResolvePostableCharacter
{
    /**
     * The character a fact may be posted for, read at the moment of posting: public, plausible and held by the
     * account that owns the webhook, with an economy feat only while the character shows its economy. Null otherwise,
     * and then nothing is posted.
     *
     * @param  array<string, int|string|null>  $facts
     */
    public function handle(int $accountId, int $characterId, DiscordEvent $event, array $facts): ?Character
    {
        $character = Character::query()->whereKey($characterId)->first(['id', 'name', 'account_id', 'is_public', 'show_economy', 'plausibility']);
        if ($character === null || $character->account_id !== $accountId || ! $character->is_public || $character->plausibility !== Character::PLAUSIBLE) {
            return null;
        }
        if ($event === DiscordEvent::Feat && Feat::tryFrom((string) ($facts['feat'] ?? ''))?->economy() !== false && ! $character->show_economy) {
            return null;
        }

        return $character;
    }
}
