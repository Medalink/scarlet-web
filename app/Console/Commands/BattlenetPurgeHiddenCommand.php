<?php

namespace App\Console\Commands;

use App\Actions\Battlenet\PurgeHidden;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('battlenet:purge-hidden')]
#[Description('Deletes the Battle.net profiles, sections, snapshots and guild member rows of the names their players hid')]
class BattlenetPurgeHiddenCommand extends Command
{
    public function handle(PurgeHidden $purge): int
    {
        $done = $purge->handle();
        $this->info("{$done['characters']} characters, {$done['members']} guild members deleted.");

        return self::SUCCESS;
    }
}
