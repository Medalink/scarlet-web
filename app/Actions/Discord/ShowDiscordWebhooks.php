<?php

namespace App\Actions\Discord;

use App\Models\Account;
use App\Models\DiscordWebhook;
use App\Support\Discord\WebhookScope;

class ShowDiscordWebhooks
{
    /**
     * Both slots of the account for /account, keyed by scope. A saved slot carries the address with its token hidden,
     * the events it is told about and, when Discord stopped accepting it, the status that disabled it. The stored
     * address itself never leaves this class.
     *
     * @return array<string, array{scope: WebhookScope, saved: bool, masked: string|null, events: list<string>, disabled_status: int|null}>
     */
    public function handle(Account $account): array
    {
        $saved = DiscordWebhook::query()->where('account_id', $account->id)->get()->keyBy(fn (DiscordWebhook $webhook): string => $webhook->scope->value);

        $slots = [];
        foreach (WebhookScope::cases() as $scope) {
            $webhook = $saved->get($scope->value);
            $slots[$scope->value] = [
                'scope' => $scope,
                'saved' => $webhook !== null,
                'masked' => $webhook?->address()?->masked(),
                'events' => $webhook === null ? [] : $webhook->events,
                'disabled_status' => $webhook?->disabled_at === null ? null : (int) $webhook->disabled_status,
            ];
        }

        return $slots;
    }
}
