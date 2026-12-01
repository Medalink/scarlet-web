<?php

namespace App\Actions\Discord;

use App\Models\Account;
use App\Models\DiscordWebhook;
use App\Support\Discord\WebhookScope;

class RemoveDiscordWebhook
{
    /** Delete the account's webhook of a slot and, with it, the ledger of what it was sent. */
    public function handle(Account $account, WebhookScope $scope): void
    {
        DiscordWebhook::query()->where('account_id', $account->id)->where('scope', $scope->value)->delete();
    }
}
