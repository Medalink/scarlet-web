<?php

namespace App\Console\Commands;

use App\Models\BnetCatalog;
use App\Models\BnetCharacter;
use App\Models\BnetCharacterSection;
use App\Models\BnetGuild;
use App\Models\BnetGuildMember;
use App\Support\Battlenet\Client;
use App\Support\Battlenet\Pacer;
use App\Support\Battlenet\Subject;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('battlenet:status')]
#[Description('Shows whether the Battle.net client is on, and what the stored profiles hold')]
class BattlenetStatusCommand extends Command
{
    public function handle(Client $client, Pacer $pacer): int
    {
        $this->line('client: '.($client->enabled() ? 'on, region '.$client->region() : 'off (no client id)'));
        $paused = $pacer->pausedFor();
        $this->line('requests: '.($paused === null ? 'running' : "paused for {$paused} s").sprintf(', %d of %d this hour (ceiling %d), %d reserved by queued reads', $pacer->usedThisHour(), (int) config('scarlet.battlenet.requests_per_hour_budget'), (int) config('scarlet.battlenet.requests_per_hour_ceiling'), $pacer->reserved()));

        foreach (Subject::cases() as $tier) {
            $rows = BnetCharacter::query()->where('tier', $tier->value);
            $this->line(sprintf(
                '%s: %d rows, %d due, %d missing',
                $tier->name,
                (clone $rows)->count(),
                (clone $rows)->where('next_at', '<=', now())->count(),
                (clone $rows)->where('misses', '>', 0)->count(),
            ));
        }
        $this->line(sprintf(
            'guilds: %d rows, %d due, %d missing, %d members',
            BnetGuild::query()->count(),
            BnetGuild::query()->where('next_at', '<=', now())->count(),
            BnetGuild::query()->where('misses', '>', 0)->count(),
            BnetGuildMember::query()->count(),
        ));
        $this->line(BnetCharacterSection::query()->count().' sections, '.BnetCatalog::query()->count().' catalog names');

        return self::SUCCESS;
    }
}
