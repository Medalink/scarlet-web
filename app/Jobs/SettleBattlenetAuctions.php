<?php

namespace App\Jobs;

use App\Actions\Prices\SettleMarkets;
use App\Contracts\BoundedJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** End the hour's auction cells: choose each cell's active market and build the install market table once (docs/DESIGN.md, Auctions). Unique while queued or running, safe to run twice. */
class SettleBattlenetAuctions implements BoundedJob, ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $timeout;

    public int $tries;

    public int $memoryMb;

    public int $uniqueFor;

    public function __construct()
    {
        $this->timeout = (int) config('scarlet.battlenet.auction_settle_timeout');
        $this->tries = (int) config('scarlet.battlenet.auction_job_tries');
        $this->memoryMb = (int) config('scarlet.battlenet.auction_job_memory_mb');
        $this->uniqueFor = $this->timeout;
    }

    public function uniqueId(): string
    {
        return 'auctions.settle';
    }

    public function handle(SettleMarkets $settle): void
    {
        $settle->handle();
    }
}
