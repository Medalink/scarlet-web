<?php

namespace App\Models;

use App\Support\Discord\DiscordEvent;
use App\Support\Discord\WebhookScope;
use App\Support\Discord\WebhookUrl;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A webhook an account pasted for its milestones. `url` is stored encrypted and hidden from every serialization.
 *
 * @property int $id
 * @property int $account_id
 * @property WebhookScope $scope
 * @property string $url
 * @property list<string> $events the `DiscordEvent` values the webhook is told about
 * @property Carbon|null $disabled_at
 * @property int|null $disabled_status the status Discord answered when it was disabled
 * @property Carbon $created_at the moment the player opted in; no fact from before it is posted
 */
class DiscordWebhook extends Model
{
    protected $guarded = [];

    protected $hidden = ['url'];

    /** @return array<string, mixed> */
    protected function casts(): array
    {
        return [
            'scope' => WebhookScope::class,
            'url' => 'encrypted',
            'events' => 'array',
            'disabled_at' => 'datetime',
        ];
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeEnabled(Builder $query): Builder
    {
        return $query->whereNull('disabled_at');
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeWanting(Builder $query, DiscordEvent $event): Builder
    {
        return $query->whereJsonContains('events', $event->value);
    }

    /** The limiter key of Send test, one for each account. */
    public static function testKey(int $accountId): string
    {
        return 'discord-test:'.$accountId;
    }

    public function wants(DiscordEvent $event): bool
    {
        return in_array($event->value, $this->events, true);
    }

    public function address(): ?WebhookUrl
    {
        return WebhookUrl::parse($this->url);
    }

    /** @return BelongsTo<Account, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /** @return HasMany<DiscordPost, $this> */
    public function posts(): HasMany
    {
        return $this->hasMany(DiscordPost::class);
    }
}
