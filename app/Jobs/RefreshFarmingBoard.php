<?php

namespace App\Jobs;

use App\Actions\Market\BuildFarmingBoard;
use App\Contracts\BoundedJob;
use App\Support\FarmingFilter;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Rank the farming board of one filter reading and keep it, off the visitor's request. One build of a reading runs at a time. */
class RefreshFarmingBoard implements BoundedJob, ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $timeout;

    public int $tries;

    public int $memoryMb;

    public int $uniqueFor = 900;

    public function __construct(public readonly string $reading)
    {
        $this->timeout = (int) config('scarlet.farming.timeout');
        $this->tries = (int) config('scarlet.farming.tries');
        $this->memoryMb = (int) config('scarlet.farming.memory_mb');
        $this->onQueue((string) config('scarlet.queues.rollups'));
    }

    public function uniqueId(): string
    {
        return 'farming-board:'.$this->reading;
    }

    public function handle(BuildFarmingBoard $board): void
    {
        $board->handle(FarmingFilter::fromReading($this->reading));
    }
}
