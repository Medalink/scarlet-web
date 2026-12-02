<?php

namespace App\Console\Commands;

use App\Actions\Battlenet\PickDueGuilds;
use App\Jobs\FetchGuild;
use App\Support\Battlenet\Client;
use App\Support\Battlenet\Pacer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('battlenet:guilds {--limit= : most guilds to queue, default scarlet.battlenet.guild_enqueue_limit}')]
#[Description('Queues the roster read of every Battle.net guild that is due, on the bulk queue')]
class BattlenetGuildsCommand extends Command
{
    public function handle(Client $client, Pacer $pacer, PickDueGuilds $pick): int
    {
        if (! $client->enabled() || $pacer->pausedFor() !== null) {
            return self::SUCCESS;
        }
        $ids = $pick->handle((int) ($this->option('limit') ?: config('scarlet.battlenet.guild_enqueue_limit')));
        foreach ($ids as $id) {
            FetchGuild::dispatch($id)->onQueue((string) config('scarlet.queues.battlenet_bulk'));
        }
        $this->info(count($ids).' queued.');

        return self::SUCCESS;
    }
}
