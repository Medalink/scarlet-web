<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * What one webhook was sent for one fact. Unique on the webhook and `fact_key`, so a fact posts once.
 *
 * @property int $id
 * @property int $discord_webhook_id
 * @property string $fact_key
 * @property Carbon|null $claimed_at set while a send is in flight or has finished; cleared when Discord was not reached
 * @property Carbon|null $posted_at
 */
class DiscordPost extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'claimed_at' => 'datetime',
            'posted_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<DiscordWebhook, $this> */
    public function webhook(): BelongsTo
    {
        return $this->belongsTo(DiscordWebhook::class, 'discord_webhook_id');
    }
}
