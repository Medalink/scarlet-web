<?php

namespace App\Actions\Discord;

use App\Models\Account;
use App\Models\DiscordWebhook;
use App\Support\Discord\SendOutcome;
use App\Support\Discord\SendResult;
use App\Support\Discord\WebhookScope;
use Illuminate\Support\Facades\RateLimiter;

class SendDiscordTest
{
    public function __construct(
        private readonly SendToDiscord $send,
        private readonly DisableDiscordWebhook $disable,
    ) {}

    /**
     * Post a titled test embed, with no fact, to the account's webhook of a slot through the same send as a milestone.
     * One test an account every `scarlet.discord.test_throttle_seconds`. Null when the slot holds no enabled webhook.
     */
    public function handle(Account $account, WebhookScope $scope): ?SendResult
    {
        $webhook = DiscordWebhook::query()->enabled()->where('account_id', $account->id)->where('scope', $scope->value)->first();
        $address = $webhook?->address();
        if ($webhook === null || $address === null) {
            return null;
        }
        if (! RateLimiter::attempt(DiscordWebhook::testKey($account->id), 1, fn (): bool => true, (int) config('scarlet.discord.test_throttle_seconds'))) {
            return new SendResult(SendOutcome::Throttled);
        }

        $result = $this->send->handle($address, [
            'allowed_mentions' => ['parse' => []],
            'embeds' => [[
                'title' => 'Scarlet test post',
                'description' => 'This webhook is connected.',
                'color' => BuildDiscordEmbed::COLOUR,
            ]],
        ]);
        if ($result->outcome === SendOutcome::Gone) {
            $this->disable->handle($webhook->id, (int) $result->status);
        }

        return $result;
    }
}
