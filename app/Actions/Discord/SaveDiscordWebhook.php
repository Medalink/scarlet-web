<?php

namespace App\Actions\Discord;

use App\Models\Account;
use App\Models\DiscordWebhook;
use App\Support\Discord\DiscordEvent;
use App\Support\Discord\SaveOutcome;
use App\Support\Discord\WebhookScope;
use App\Support\Discord\WebhookUrl;

class SaveDiscordWebhook
{
    /**
     * Store the webhook of one slot of the account and the events it is told about. A URL that is not a Discord webhook
     * address stores nothing. An empty URL keeps the stored one and changes the events only. A new URL replaces the
     * stored one and enables the webhook again; the ledger of what it was sent stays. Nothing here is logged.
     *
     * @param  list<string>  $events  `DiscordEvent` values; anything else is dropped
     */
    public function handle(Account $account, WebhookScope $scope, string $url, array $events): SaveOutcome
    {
        $events = array_values(array_intersect(DiscordEvent::values(), $events));
        $webhook = DiscordWebhook::query()->where('account_id', $account->id)->where('scope', $scope->value)->first();

        if (trim($url) === '') {
            if ($webhook === null) {
                return SaveOutcome::NoUrl;
            }
            $webhook->update(['events' => $events]);

            return SaveOutcome::Saved;
        }

        $address = WebhookUrl::parse($url);
        if ($address === null) {
            return SaveOutcome::BadUrl;
        }
        DiscordWebhook::query()->updateOrCreate(
            ['account_id' => $account->id, 'scope' => $scope->value],
            ['url' => $address->url(), 'events' => $events, 'disabled_at' => null, 'disabled_status' => null],
        );

        return SaveOutcome::Saved;
    }
}
