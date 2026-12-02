<?php

namespace App\Console\Commands;

use App\Actions\Rulesets\LearnRealms;
use App\Actions\Rulesets\RefileSessions;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('rulesets:refile')]
#[Description('Re-decides every realm from the rulesets of its characters, then files every session under the ruleset of its character, decoding the ones that sit under another')]
class RefileRulesetsCommand extends Command
{
    public function handle(LearnRealms $realms, RefileSessions $refile): int
    {
        $this->info($realms->handle().' realms re-decided.');
        $this->info($refile->handle().' sessions queued.');

        return self::SUCCESS;
    }
}
