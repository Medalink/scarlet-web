<?php

namespace App\Jobs;

use App\Actions\Battlenet\DiscoverAuctionHouses;
use App\Actions\Battlenet\MapAuctionHouses;
use App\Contracts\BoundedJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Files the auction houses of the index and maps the unmapped ones to market cells (docs/DESIGN.md, Auctions). One at a time, safe to run twice. */
class MapBattlenetAuctionHouses implements BoundedJob, ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $timeout;

    public int $tries;

    public int $memoryMb;

    public int $uniqueFor;

    public function __construct()
    {
        $this->timeout = (int) config('scarlet.battlenet.auction_map_timeout');
        $this->tries = 1;
        $this->memoryMb = (int) config('scarlet.battlenet.auction_job_memory_mb');
        $this->uniqueFor = $this->timeout;
    }

    public function uniqueId(): string
    {
        return 'map-auction-houses';
    }

    public function handle(DiscoverAuctionHouses $discover, MapAuctionHouses $map): void
    {
        if ($discover->handle() !== null) {
            $map->handle();
        }
    }
}
