<?php

namespace App\Console\Commands;

use App\Actions\Battlenet\PruneRenders;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('renders:prune')]
#[Description('Deletes the stored character renders that no character names and that are older than the grace days')]
class PruneRendersCommand extends Command
{
    public function handle(PruneRenders $prune): int
    {
        $this->line('deleted: '.$prune->handle());

        return self::SUCCESS;
    }
}
