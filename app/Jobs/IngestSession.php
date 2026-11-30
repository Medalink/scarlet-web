<?php

namespace App\Jobs;

use App\Actions\Ingest\DecodeSession;
use App\Contracts\BoundedJob;
use App\Support\Database\Conflict;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Decode one session of one character into rows. Identified by the pair, so a burst of uploads queues it
 * once; the identity is released when the job starts, so a part that arrives while it runs queues it again.
 */
class IngestSession implements BoundedJob, ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    /** How long a run that found the decode lock busy stays off the queue before it tries again. */
    private const int BUSY_RETRY_SECONDS = 10;

    public int $timeout;

    public int $tries;

    public int $memoryMb;

    public int $uniqueFor = 900;

    /** @var list<int> */
    public array $backoff = [10, 60];

    public bool $backfill = false;

    public function __construct(public readonly int $characterId, public readonly int $sessionStart, bool $backfill = false)
    {
        $this->backfill = $backfill;
        $this->timeout = (int) config('scarlet.ingest.timeout');
        $this->tries = (int) config('scarlet.ingest.tries');
        $this->memoryMb = (int) config('scarlet.ingest.memory_mb');
        $this->onQueue((string) config($this->backfill ? 'scarlet.queues.backfill' : 'scarlet.queues.ingest'));
    }

    public function uniqueId(): string
    {
        return ($this->backfill ? 'backfill:' : '').$this->characterId.':'.$this->sessionStart;
    }

    /** One decode of a session at a time, on any host: a live upload and a backfill of the same session wait for each other.
     * A run that finds the lock busy goes back on the queue instead of waiting inside its own timeout budget, so the
     * decode always has the full `scarlet.ingest.timeout` when it runs (issue #45). It runs out of tries only when
     * the lock stays busy for every one of the `scarlet.ingest.tries` tries. */
    public function handle(DecodeSession $decode): void
    {
        $lock = Cache::lock($this->decodeLockKey(), $this->timeout + 30);
        if (! $lock->get()) {
            $this->release(self::BUSY_RETRY_SECONDS);

            return;
        }

        try {
            $this->spendAttempt();
            $decode->handle($this->characterId, $this->sessionStart, $this->backfill);
        } catch (Throwable $e) {
            if (Conflict::lost($e)) {
                $this->refundAttempt();
            }
            $this->keepError($e);

            throw $e;
        } finally {
            $lock->release();
        }
    }

    /** Give back the attempt `spendAttempt` took, for a run that lost a conflict and is retried by the queue. */
    private function refundAttempt(): void
    {
        DB::table('parts')
            ->where('character_id', $this->characterId)
            ->where('session_start', $this->sessionStart)
            ->whereNull('decoded_at')
            ->where('failed_attempts', '>', 0)
            ->update(['failed_attempts' => DB::raw('failed_attempts - 1')]);
    }

    /**
     * Spend one of the session's parts' failure budget (`config('scarlet.ingest.sweep_max_failures')`) before the
     * decode starts, so a run that never reaches a catch (a PHP memory fatal, a timeout kill) is counted too: the
     * sweep stops queueing a part whose attempts are spent.
     */
    private function spendAttempt(): void
    {
        DB::table('parts')
            ->where('character_id', $this->characterId)
            ->where('session_start', $this->sessionStart)
            ->whereNull('decoded_at')
            ->update(['failed_attempts' => DB::raw('failed_attempts + 1')]);
    }

    private function keepError(Throwable $e): void
    {
        DB::table('parts')
            ->where('character_id', $this->characterId)
            ->where('session_start', $this->sessionStart)
            ->whereNull('decoded_at')
            ->update(['last_error' => mb_substr($e->getMessage(), 0, 2000)]);
    }

    private function decodeLockKey(): string
    {
        return 'decode:'.$this->characterId.':'.$this->sessionStart;
    }
}
