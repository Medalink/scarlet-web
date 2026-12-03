<?php

namespace App\Console\Commands;

use App\Jobs\FetchItemIcons;
use App\Support\Battlenet\Client;
use App\Support\Battlenet\Pacer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('battlenet:item-icons {--limit= : most items to ask for, default scarlet.battlenet.item_icon_limit}')]
#[Description('Queues one read of Blizzard item media for worn items the art map lacks, on the bulk queue')]
class BattlenetItemIconsCommand extends Command
{
    public function handle(Client $client, Pacer $pacer): int
    {
        if (! $client->enabled() || $pacer->pausedFor() !== null) {
            return self::SUCCESS;
        }
        FetchItemIcons::dispatch((int) ($this->option('limit') ?: config('scarlet.battlenet.item_icon_limit')))
            ->onQueue((string) config('scarlet.queues.battlenet_bulk'));
        $this->info('queued.');

        return self::SUCCESS;
    }
}
