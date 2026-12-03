<?php

namespace App\Console\Commands;

use App\Actions\Prices\RollAuctionMedians;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('auctions:roll')]
#[Description('Sets the 7 and 30 day medians of Blizzard\'s auction prices from their daily medians')]
class AuctionsRollCommand extends Command
{
    public function handle(RollAuctionMedians $roll): int
    {
        $this->info($roll->handle().' rows.');

        return self::SUCCESS;
    }
}
