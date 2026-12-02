<?php

namespace App\Jobs;

use App\Actions\Release\FetchAppReleases;
use App\Contracts\BoundedJob;
use App\Support\AppDownload;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;

/** Read the GitHub releases of the app and keep them, off the visitor's request. */
class RefreshAppReleases implements BoundedJob, ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $timeout;

    public int $tries;

    public int $memoryMb;

    public int $uniqueFor = 900;

    public function __construct()
    {
        $this->timeout = (int) config('scarlet.app_download.job_timeout');
        $this->tries = (int) config('scarlet.app_download.job_tries');
        $this->memoryMb = (int) config('scarlet.app_download.job_memory_mb');
        $this->onQueue((string) config('scarlet.queues.default'));
    }

    public function handle(FetchAppReleases $releases): void
    {
        if (Cache::has(AppDownload::freshKey())) {
            return;
        }
        $releases->handle();
    }
}
