<?php

namespace App\Actions\Discord;

use App\Models\DiscordPost;
use App\Models\DiscordWebhook;
use App\Support\Discord\DiscordEvent;
use App\Support\Discord\SendOutcome;
use App\Support\Discord\SendResult;

class PostFactToDiscord
{
    public function __construct(
        private readonly ResolvePostableCharacter $postable,
        private readonly BuildDiscordEmbed $embed,
        private readonly SendToDiscord $send,
        private readonly DisableDiscordWebhook $disable,
    ) {}

    /**
     * Post one fact to one webhook at most once, and only a fact whose time (`at`) is not before the webhook was
     * created: what happened before the player opted in never posts, and a webhook removed and added again is a new
     * row with a new creation time. The ledger row of the fact is claimed before the request, by an
     * update that matches only an unclaimed, unposted row, so a retry, a duplicate delivery or a decode of the same
     * session finds the claim taken. Discord answered `RateLimited` or `Unavailable`: the claim is released and the
     * caller tries again later. `Uncertain`: the claim stays, since Discord may have posted. Null when nothing was sent.
     *
     * @param  array<string, int|string|null>  $facts
     */
    public function handle(int $webhookId, int $characterId, string $event, string $key, array $facts): ?SendResult
    {
        $kind = DiscordEvent::tryFrom($event);
        $webhook = DiscordWebhook::query()->enabled()->find($webhookId);
        $address = $webhook?->address();
        if ($kind === null || $webhook === null || $address === null || ! $webhook->wants($kind) || $this->beforeOptIn($webhook, $facts)) {
            return null;
        }
        $character = $this->postable->handle($webhook->account_id, $characterId, $kind, $facts);
        if ($character === null || ! $this->claim($webhook->id, $key)) {
            return null;
        }

        $result = $this->send->handle($address, $this->embed->handle($character->name, $kind, $facts));
        $this->settle($webhook->id, $key, $result);

        return $result;
    }

    /** @param array<string, int|string|null> $facts */
    private function beforeOptIn(DiscordWebhook $webhook, array $facts): bool
    {
        return (int) ($facts['at'] ?? 0) < $webhook->created_at->getTimestamp();
    }

    private function claim(int $webhookId, string $key): bool
    {
        DiscordPost::query()->insertOrIgnore(['discord_webhook_id' => $webhookId, 'fact_key' => $key, 'created_at' => now()]);

        return DiscordPost::query()->where('discord_webhook_id', $webhookId)->where('fact_key', $key)
            ->whereNull('claimed_at')->whereNull('posted_at')->update(['claimed_at' => now()]) === 1;
    }

    private function settle(int $webhookId, string $key, SendResult $result): void
    {
        $post = DiscordPost::query()->where('discord_webhook_id', $webhookId)->where('fact_key', $key);
        match ($result->outcome) {
            SendOutcome::Sent => $post->update(['posted_at' => now()]),
            SendOutcome::RateLimited, SendOutcome::Unavailable => $post->update(['claimed_at' => null]),
            SendOutcome::Gone => $this->disable->handle($webhookId, (int) $result->status),
            SendOutcome::Rejected, SendOutcome::Uncertain, SendOutcome::Throttled => null,
        };
    }
}
