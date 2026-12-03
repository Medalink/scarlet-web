<?php

namespace App\Console\Commands;

use App\Actions\Battlenet\EnrollSubjects;
use App\Support\Battlenet\Client;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('battlenet:enroll')]
#[Description('Gives every uploaded character and recent combat log player a row to read the Battle.net profile into')]
class BattlenetEnrollCommand extends Command
{
    public function handle(Client $client, EnrollSubjects $enroll): int
    {
        if (! $client->enabled()) {
            $this->line('The Battle.net client is off: no client id.');

            return self::SUCCESS;
        }
        $done = $enroll->handle();
        $this->info("{$done['uploaders']} uploaders, {$done['logged']} logged players, {$done['dropped']} dropped, {$done['moved']} brought forward.");

        return self::SUCCESS;
    }
}
