<?php

namespace App\Jobs;

use App\Actions\Feats\QueueClassStandings;
use App\Actions\Feats\RecordFeatTiers;
use App\Actions\Feats\StoreCharacterFeats;
use App\Contracts\BoundedJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Count and store the feats of one character. Identified by the character, so the decodes of one
 * upload queue it once; it counts from the base tables, so it reads the decode of its own session. A backfill recount
 * waits on the single-process backfill queue behind the batch, so all decodes of a character in a batch share one recount.
 */
class RefreshCharacterFeats implements BoundedJob, ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $timeout;

    public int $tries;

    public int $memoryMb;

    public int $uniqueFor = 3600;

    public function __construct(public readonly int $characterId, public readonly bool $backfill = false)
    {
        $this->timeout = (int) config('scarlet.feats.timeout');
        $this->tries = (int) config('scarlet.feats.tries');
        $this->memoryMb = (int) config('scarlet.feats.memory_mb');
        $this->onQueue((string) config($this->backfill ? 'scarlet.queues.backfill' : 'scarlet.queues.ingest'));
    }

    public function uniqueId(): string
    {
        return 'feats:'.($this->isBackfill() ? 'backfill:' : '').$this->characterId;
    }

    private function isBackfill(): bool
    {
        return isset($this->backfill) && $this->backfill; // @phpstan-ignore isset.initializedProperty (jobs serialized before the backfill deploy lack the property)
    }

    public function handle(StoreCharacterFeats $store, RecordFeatTiers $tiers, QueueClassStandings $standings): void
    {
        $tiers->handle($this->characterId, fn () => $store->handle($this->characterId), $this->isBackfill());
        $standings->handle($this->characterId);
    }
}
