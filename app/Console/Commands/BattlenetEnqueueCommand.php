<?php

namespace App\Console\Commands;

use App\Actions\Battlenet\PickDueCharacters;
use App\Jobs\FetchCharacter;
use App\Support\Battlenet\Client;
use App\Support\Battlenet\Pacer;
use App\Support\Battlenet\PickedRead;
use App\Support\Battlenet\Subject;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('battlenet:enqueue {--limit= : most characters to queue, default scarlet.battlenet.enqueue_limit}')]
#[Description('Queues the read of every Battle.net profile that is due, as many as the hour\'s request budget fits after the reads already queued, Uploaders on their own queue')]
class BattlenetEnqueueCommand extends Command
{
    public function handle(Client $client, Pacer $pacer, PickDueCharacters $pick): int
    {
        if (! $client->enabled() || $pacer->pausedFor() !== null) {
            return self::SUCCESS;
        }
        $limit = (int) ($this->option('limit') ?: config('scarlet.battlenet.enqueue_limit'));
        $room = max(0, $pacer->remaining() - $pacer->reserved());
        $picked = $pick->handle($limit, $room);
        foreach ($picked as $id => $read) {
            $pacer->reserve($id, $read->cost);
            FetchCharacter::dispatch($id)->onQueue((string) config($read->tier === Subject::Uploader ? 'scarlet.queues.battlenet' : 'scarlet.queues.battlenet_bulk'));
        }
        $this->info(count($picked).' queued for '.array_sum(array_map(fn (PickedRead $read): int => $read->cost, $picked))." requests, {$room} free in the hour's budget.");

        return self::SUCCESS;
    }
}
