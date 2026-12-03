<?php

namespace App\Console\Commands;

use App\Actions\Battlenet\ReadPlayableNames;
use App\Support\Battlenet\Client;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('battlenet:names')]
#[Description('Reads the names of Blizzard\'s races, classes and talent trees into the catalog')]
class BattlenetNamesCommand extends Command
{
    public function handle(Client $client, ReadPlayableNames $read): int
    {
        if (! $client->enabled()) {
            $this->line('The Battle.net client is off: no client id.');

            return self::SUCCESS;
        }
        $stored = $read->handle();
        if ($stored === null) {
            $this->warn('The names could not be read; the stored ones stay.');

            return self::FAILURE;
        }
        $this->info("{$stored} names stored.");

        return self::SUCCESS;
    }
}
