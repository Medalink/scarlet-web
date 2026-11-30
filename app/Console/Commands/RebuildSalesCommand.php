<?php

namespace App\Console\Commands;

use App\Actions\Sales\QueueStaleSales;
use App\Actions\Sales\SweepStagedSales;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('sales:rebuild')]
#[Description('Deletes the staged rows dead builds left, then queues a rebuild of the next characters whose sales and holdings rows are missing or older than their parts')]
class RebuildSalesCommand extends Command
{
    public function handle(SweepStagedSales $sweep, QueueStaleSales $stale): int
    {
        $this->info($sweep->handle().' stale staged rows deleted.');
        $this->info($stale->handle().' characters queued.');

        return self::SUCCESS;
    }
}
