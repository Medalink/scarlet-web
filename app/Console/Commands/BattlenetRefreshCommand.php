<?php

namespace App\Console\Commands;

use App\Actions\Battlenet\PickDueCharacters;
use App\Actions\Battlenet\RefreshCharacter;
use App\Models\BnetCharacter;
use App\Support\Battlenet\Client;
use App\Support\Battlenet\Outcome;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('battlenet:refresh {name? : name_key of one character, read whether or not it is due} {--limit=50 : most due characters to read}')]
#[Description('Reads Battle.net profiles in this process: one named character, or the due ones until the API asks to slow down')]
class BattlenetRefreshCommand extends Command
{
    public function handle(Client $client, PickDueCharacters $pick, RefreshCharacter $refresh): int
    {
        if (! $client->enabled()) {
            $this->line('The Battle.net client is off: no client id.');

            return self::SUCCESS;
        }
        $name = $this->argument('name');
        $ids = is_string($name)
            ? BnetCharacter::query()->where('region', $client->region())->where('name_key', mb_strtolower($name))->pluck('id')->all()
            : array_keys($pick->handle((int) $this->option('limit'), PHP_INT_MAX));
        $counts = [];
        foreach ($ids as $id) {
            $outcome = $refresh->handle((int) $id);
            if ($outcome === null) {
                continue;
            }
            $counts[$outcome->name] = ($counts[$outcome->name] ?? 0) + 1;
            if ($outcome === Outcome::Transient) {
                break;
            }
        }
        foreach ($counts as $outcome => $count) {
            $this->line("{$outcome}: {$count}");
        }

        return self::SUCCESS;
    }
}
