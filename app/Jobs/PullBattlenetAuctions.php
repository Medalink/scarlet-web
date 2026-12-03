<?php

namespace App\Jobs;

use App\Actions\Prices\PullAuctionCell;
use App\Contracts\BoundedJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Read the auction houses of one market cell from Blizzard and store their prices (docs/DESIGN.md, Auctions). Unique per cell, safe to run twice. */
class PullBattlenetAuctions implements BoundedJob, ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $timeout;

    public int $tries;

    public int $memoryMb;

    public int $uniqueFor;

    public function __construct(public readonly string $ruleset, public readonly string $faction, public readonly string $region)
    {
        $this->timeout = (int) config('scarlet.battlenet.auction_job_timeout');
        $this->tries = (int) config('scarlet.battlenet.auction_job_tries');
        $this->memoryMb = (int) config('scarlet.battlenet.auction_job_memory_mb');
        $this->uniqueFor = $this->timeout;
    }

    public function uniqueId(): string
    {
        return implode('.', ['auctions', $this->ruleset, $this->faction, $this->region]);
    }

    public function handle(PullAuctionCell $pull): void
    {
        $pull->handle($this->ruleset, $this->faction, $this->region);
    }
}
