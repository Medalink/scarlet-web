<?php

namespace App\Jobs;

use App\Actions\Battlenet\LearnItemIcons;
use App\Contracts\BoundedJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Ask Blizzard's item media for the icons of worn items the art map lacks (docs/DESIGN.md, Battle.net game data, Item icons). One at a time, safe to run twice. */
class FetchItemIcons implements BoundedJob, ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $timeout;

    public int $tries;

    public int $memoryMb;

    public int $uniqueFor;

    public function __construct(public readonly int $limit)
    {
        $this->timeout = (int) config('scarlet.battlenet.job_timeout');
        $this->tries = (int) config('scarlet.battlenet.job_tries');
        $this->memoryMb = (int) config('scarlet.battlenet.job_memory_mb');
        $this->uniqueFor = $this->timeout;
    }

    public function uniqueId(): string
    {
        return 'item-icons';
    }

    public function handle(LearnItemIcons $learn): void
    {
        $learn->handle($this->limit);
    }
}
