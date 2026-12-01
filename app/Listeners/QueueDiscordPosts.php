<?php

namespace App\Listeners;

use App\Contracts\BoundedJob;
use App\Contracts\DiscordFact;
use App\Jobs\PostToDiscord;
use App\Models\Character;
use App\Models\DiscordWebhook;
use App\Support\Discord\FactAge;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Queue one post for each enabled webhook of the character's account that subscribes to the fact. The character's
 * visibility is judged when the post is made, not here.
 */
class QueueDiscordPosts implements BoundedJob, ShouldQueue
{
    public int $timeout;

    public int $tries;

    public int $memoryMb;

    public string $queue;

    public function __construct()
    {
        $this->timeout = (int) config('scarlet.discord.timeout');
        $this->tries = (int) config('scarlet.discord.tries');
        $this->memoryMb = (int) config('scarlet.discord.memory_mb');
        $this->queue = (string) config('scarlet.queues.discord');
    }

    public function handle(DiscordFact $fact): void
    {
        $accountId = Character::query()->whereKey($fact->characterId())->value('account_id');
        if ($accountId === null || ! FactAge::fresh($fact->sessionStart())) {
            return;
        }

        $webhooks = DiscordWebhook::query()->enabled()->where('account_id', $accountId)->get(['id', 'account_id', 'events']);
        foreach ($webhooks as $webhook) {
            if ($webhook->wants($fact->event())) {
                PostToDiscord::dispatch($webhook->id, $fact->characterId(), $fact->event()->value, $fact->key(), $fact->facts());
            }
        }
    }
}
