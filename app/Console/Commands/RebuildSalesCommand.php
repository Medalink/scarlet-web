<?php

namespace App\Console\Commands;

use App\Actions\Sales\QueueStaleSales;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('sales:rebuild')]
#[Description('Queues a rebuild of the next characters whose sales and holdings rows are missing or older than their parts')]
class RebuildSalesCommand extends Command
{
    public function handle(QueueStaleSales $stale): int
    {
        $this->info($stale->handle().' characters queued.');

        return self::SUCCESS;
    }
}
