<?php

namespace App\Console\Commands;

use App\Actions\Battlenet\RecordSnapshot;
use App\Models\BnetCharacter;
use App\Support\HiddenPlayers;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('battlenet:snapshots')]
#[Description('Writes the snapshot of every stored profile with a login from its stored sections, with no request to Blizzard')]
class BattlenetSnapshotsCommand extends Command
{
    private const int CHUNK = 500;

    public function handle(RecordSnapshot $snapshot): int
    {
        $written = 0;
        BnetCharacter::query()
            ->whereNotNull('last_login_at')
            ->whereHas('sections')
            ->whereNotIn('name_key', HiddenPlayers::keysQuery())
            ->chunkById(self::CHUNK, function ($characters) use ($snapshot, &$written): void {
                foreach ($characters as $character) {
                    $written += $snapshot->handle($character) ? 1 : 0;
                }
            });
        $this->info("{$written} snapshots written.");

        return self::SUCCESS;
    }
}
