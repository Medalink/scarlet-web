<?php

namespace App\Console\Commands;

use App\Actions\Battlenet\DiscoverAuctionHouses;
use App\Jobs\MapBattlenetAuctionHouses;
use App\Jobs\PullBattlenetAuctions;
use App\Jobs\SettleBattlenetAuctions;
use App\Models\AuctionHouse;
use App\Support\Battlenet\Client;
use App\Support\Battlenet\Pacer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('auctions:pull {--now : read the cells here instead of on the auctions queue}')]
#[Description('Reads the auction houses mapped to a market cell from Blizzard and stores their prices, one job for each cell and one that settles the markets after them')]
class AuctionsPullCommand extends Command
{
    public function handle(Client $client, Pacer $pacer, DiscoverAuctionHouses $discover): int
    {
        if (! $client->enabled() || $pacer->pausedFor() !== null) {
            return self::SUCCESS;
        }
        if (($discover->handle() ?? 0) > 0) {
            MapBattlenetAuctionHouses::dispatch()->onQueue((string) config('scarlet.queues.battlenet_auctions'));
        }
        $cells = AuctionHouse::query()->where('region', $client->region())->whereNotNull('ruleset')->distinct()->orderBy('ruleset')->orderBy('faction')->get(['ruleset', 'faction']);
        $jobs = [...$cells->map(fn (AuctionHouse $cell): PullBattlenetAuctions => new PullBattlenetAuctions((string) $cell->ruleset, $cell->faction->value, $client->region())), new SettleBattlenetAuctions];
        foreach ($jobs as $job) {
            if ($this->option('now')) {
                dispatch_sync($job);

                continue;
            }
            dispatch($job->onQueue((string) config('scarlet.queues.battlenet_auctions')));
        }
        $this->info(count($cells).' cells.');

        return self::SUCCESS;
    }
}
