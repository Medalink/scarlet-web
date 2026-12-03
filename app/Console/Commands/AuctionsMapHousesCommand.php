<?php

namespace App\Console\Commands;

use App\Jobs\MapBattlenetAuctionHouses;
use App\Support\Battlenet\Client;
use App\Support\Battlenet\Pacer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('auctions:map-houses {--now : run it here instead of on the bulk queue}')]
#[Description('Files Blizzard\'s auction houses and maps unmapped ones to the market cell their prices match')]
class AuctionsMapHousesCommand extends Command
{
    public function handle(Client $client, Pacer $pacer): int
    {
        if (! $client->enabled() || $pacer->pausedFor() !== null) {
            return self::SUCCESS;
        }
        if ($this->option('now')) {
            MapBattlenetAuctionHouses::dispatchSync();
            $this->info('Mapped.');

            return self::SUCCESS;
        }
        MapBattlenetAuctionHouses::dispatch()->onQueue((string) config('scarlet.queues.battlenet_auctions'));
        $this->info('Queued.');

        return self::SUCCESS;
    }
}
