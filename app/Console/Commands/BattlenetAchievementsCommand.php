<?php

namespace App\Console\Commands;

use App\Actions\Battlenet\ReadAchievementMeanings;
use App\Support\Battlenet\Client;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('battlenet:achievements')]
#[Description('Reads what each of Blizzard\'s achievements is about (a level, a skill, a zone) into the catalog')]
class BattlenetAchievementsCommand extends Command
{
    public function handle(Client $client, ReadAchievementMeanings $read): int
    {
        if (! $client->enabled()) {
            $this->line('The Battle.net client is off: no client id.');

            return self::SUCCESS;
        }
        $result = $read->handle();
        if ($result === null) {
            $this->warn('The achievements could not be read: the index is unreadable or no profession name is stored (run battlenet:names).');

            return self::FAILURE;
        }
        $this->info("{$result['stored']} of {$result['listed']} achievements stored.");

        return $result['complete'] ? self::SUCCESS : self::FAILURE;
    }
}
