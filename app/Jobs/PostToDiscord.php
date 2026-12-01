<?php

namespace App\Jobs;

use App\Actions\Discord\PostFactToDiscord;
use App\Contracts\BoundedJob;
use App\Support\Discord\SendOutcome;
use DateTimeInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

/**
 * Post one fact of one character to one webhook. Identified by the webhook and the fact, and safe to run twice: the
 * ledger lets a fact go out once (PostFactToDiscord). A rate limit or an unreachable Discord releases the job until
 * `retryUntil()` or the tries run out, and then the job ends with one warning and no failed-jobs row. The claim was
 * released, so a later decode of the same recent session may offer the fact again.
 */
class PostToDiscord implements BoundedJob, ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $timeout;

    public int $tries;

    public int $memoryMb;

    public int $uniqueFor = 86400;

    /** @var list<int> seconds before a retry after an exception, the last one repeating */
    public array $backoff = [30, 120, 600];

    /** @param array<string, int|string|null> $facts */
    public function __construct(
        public readonly int $webhookId,
        public readonly int $characterId,
        public readonly string $event,
        public readonly string $key,
        public readonly array $facts,
    ) {
        $this->timeout = (int) config('scarlet.discord.timeout');
        $this->tries = (int) config('scarlet.discord.tries');
        $this->memoryMb = (int) config('scarlet.discord.memory_mb');
        $this->onQueue((string) config('scarlet.queues.discord'));
    }

    public function uniqueId(): string
    {
        return 'discord:'.$this->webhookId.':'.$this->key;
    }

    public function retryUntil(): DateTimeInterface
    {
        return now()->addHours((int) config('scarlet.discord.retry_hours'));
    }

    public function handle(PostFactToDiscord $post): void
    {
        $result = $post->handle($this->webhookId, $this->characterId, $this->event, $this->key, $this->facts);
        if ($result === null) {
            return;
        }
        if ($result->outcome === SendOutcome::RateLimited) {
            $this->retryIn($result->retryAfter);
        }
        if ($result->outcome === SendOutcome::Unavailable) {
            $this->retryIn(min(30 * $this->attempts(), (int) config('scarlet.discord.retry_after_cap_seconds')));
        }
    }

    private function retryIn(int $seconds): void
    {
        $until = $this->job?->retryUntil();
        if ($this->attempts() < $this->tries && ($until === null || now()->addSeconds($seconds)->getTimestamp() <= $until)) {
            $this->release($seconds);

            return;
        }

        Log::warning('A Discord post was dropped after its retries.', ['webhook' => $this->webhookId, 'fact' => $this->key]);
        $this->delete();
    }
}
