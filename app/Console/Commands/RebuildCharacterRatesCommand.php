<?php

namespace App\Console\Commands;

use App\Actions\Rollups\RebuildCharacterRates;
use App\Actions\Rollups\RebuildZoneRates;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('characters:rates')]
#[Description('Rebuilds character_rates_bracket, the percentiles of kills, XP, deaths, quests, miles, jumps, crafts and gathers an hour and hours a level by ruleset, class and ten-level bracket that a character page compares against, and zone_rates_bracket, the quartiles of XP an hour by zone')]
class RebuildCharacterRatesCommand extends Command
{
    public function handle(RebuildCharacterRates $rebuild, RebuildZoneRates $zones): int
    {
        $this->line('wrote '.$rebuild->handle().' rows');
        $this->line('wrote '.$zones->handle().' zone rows');

        return self::SUCCESS;
    }
}
