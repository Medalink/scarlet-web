<?php

namespace App\Console\Commands;

use App\Actions\Admin\LinkCharacters;
use App\Support\Exceptions\CharacterLinkRefused;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('characters:link {former : Name-Surname of the older character, whose row survives} {current : Name-Surname of the newer character, whose row is removed and whose name the survivor takes}')]
#[Description('Joins two characters that are one player (a rename the server never saw a GUID for) into the older one, which takes the newer name')]
class LinkCharactersCommand extends Command
{
    public function handle(LinkCharacters $link): int
    {
        try {
            $result = $link->handle((string) $this->argument('former'), (string) $this->argument('current'));
        } catch (CharacterLinkRefused $refused) {
            $this->error($refused->getMessage());

            return self::FAILURE;
        }

        if (! $result['linked']) {
            $this->info("{$result['name']} is already linked to {$this->argument('former')}; nothing changed.");
            $this->line("sessions queued to decode: {$result['sessions']}");

            return self::SUCCESS;
        }

        $this->info("Linked {$this->argument('former')} and {$this->argument('current')} into character {$result['character_id']}, {$result['name']}.");
        $this->line("parts moved: {$result['parts']}");
        $this->line("sessions queued to decode: {$result['sessions']}");
        $this->line('former names: '.implode(', ', $result['names']));

        return self::SUCCESS;
    }
}
