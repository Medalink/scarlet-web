<?php

namespace App\Actions\Discord;

use App\Models\DiscordWebhook;

class DisableDiscordWebhook
{
    /** Stop a webhook Discord no longer accepts, with the status it answered. A webhook already disabled keeps its first status. */
    public function handle(int $webhookId, int $status): void
    {
        DiscordWebhook::query()->whereKey($webhookId)->whereNull('disabled_at')->update(['disabled_at' => now(), 'disabled_status' => $status]);
    }
}
