<?php

namespace App\Jobs;

use App\Actions\Sales\BuildCharacterSales;
use App\Contracts\BoundedJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Build one character's sales, holdings and summary again (docs/DESIGN.md, Sales and holdings). Identified by the
 * character, so a burst of decodes queues it once; the identity is released when the job starts, so a decode that
 * finishes while it runs queues it again. A run whose parts are the ones the stored summary was built from does nothing.
 */
class RebuildCharacterSales implements BoundedJob, ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $timeout;

    public int $tries;

    public int $memoryMb;

    public int $uniqueFor = 900;

    /** @var list<int> */
    public array $backoff = [10, 60];

    public function __construct(public readonly int $characterId, public readonly bool $backfill = false)
    {
        $this->timeout = (int) config('scarlet.sales.timeout');
        $this->tries = (int) config('scarlet.sales.tries');
        $this->memoryMb = (int) config('scarlet.sales.memory_mb');
        $this->onQueue((string) config($this->backfill ? 'scarlet.queues.backfill' : 'scarlet.queues.ingest'));
    }

    public function uniqueId(): string
    {
        return 'sales:'.($this->backfill ? 'backfill:' : '').$this->characterId;
    }

    public function handle(BuildCharacterSales $build): void
    {
        $build->handle($this->characterId);
    }
}
