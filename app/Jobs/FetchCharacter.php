<?php

namespace App\Jobs;

use App\Actions\Battlenet\RefreshCharacter;
use App\Contracts\BoundedJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Read one character's profile from Blizzard (docs/DESIGN.md, Battle.net game data). Unique per character, safe to run twice. */
class FetchCharacter implements BoundedJob, ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $timeout;

    public int $tries;

    public int $memoryMb;

    public int $uniqueFor;

    public function __construct(public readonly int $characterId)
    {
        $this->timeout = (int) config('scarlet.battlenet.job_timeout');
        $this->tries = (int) config('scarlet.battlenet.job_tries');
        $this->memoryMb = (int) config('scarlet.battlenet.job_memory_mb');
        $this->uniqueFor = (int) config('scarlet.battlenet.retry_minutes') * 60;
    }

    public function uniqueId(): string
    {
        return (string) $this->characterId;
    }

    public function handle(RefreshCharacter $refresh): void
    {
        $refresh->handle($this->characterId);
    }
}
