<?php

namespace App\Actions\Battlenet;

use App\Models\BnetCatalog;
use App\Models\BnetCharacter;
use App\Models\BnetCharacterSection;
use App\Support\Battlenet\Client;
use App\Support\Battlenet\Outcome;
use App\Support\Battlenet\Refusals;
use App\Support\Battlenet\Result;
use App\Support\Battlenet\Section;
use App\Support\Battlenet\Space;
use App\Support\Battlenet\Trimmed;

class FetchSections
{
    private const int NAMES_PER_INSERT = 500;

    public function __construct(private readonly Client $client) {}

    /**
     * Reads the sections the tier keeps and stores each as it arrives: all of them when the character logged in since
     * they were read, else only those not stored yet. A body that is not the shape the code reads is not stored.
     */
    public function handle(BnetCharacter $character): Result
    {
        $stale = $character->sections_login_at === null || ($character->last_login_at !== null && $character->last_login_at->greaterThan($character->sections_login_at));
        $held = $stale ? [] : BnetCharacterSection::query()->where('character_id', $character->id)->pluck('section')->all();
        $unreadable = false;
        foreach (Section::forTier($character->tier) as $section) {
            if (in_array($section->value, $held, true)) {
                continue;
            }
            $result = $this->client->get(Space::Profile, 'profile/wow/character/'.rawurlencode($character->name_key).'/'.$section->path());
            if ($result->outcome === Outcome::Transient || $result->outcome === Outcome::Refused) {
                return $result;
            }
            if ($result->outcome === Outcome::Missing) {
                BnetCharacterSection::query()->where('character_id', $character->id)->where('section', $section->value)->delete();

                continue;
            }
            $trimmed = $section->trim($result->json ?? []);
            if ($trimmed === null) {
                Refusals::warn($section->path());
                $unreadable = true;

                continue;
            }
            $this->store($character, $section, $trimmed);
        }

        return Result::of($unreadable ? Outcome::Refused : Outcome::Ok);
    }

    private function store(BnetCharacter $character, Section $section, Trimmed $trimmed): void
    {
        BnetCharacterSection::query()->upsert(
            [['character_id' => $character->id, 'section' => $section->value, 'body' => json_encode($trimmed->body, JSON_THROW_ON_ERROR), 'fetched_at' => now()->toDateTimeString()]],
            ['character_id', 'section'],
            ['body', 'fetched_at'],
        );
        foreach (array_chunk($trimmed->names, self::NAMES_PER_INSERT) as $names) {
            BnetCatalog::query()->insertOrIgnore(array_map(fn (array $name): array => ['kind' => $name['kind']->value, 'id' => $name['id'], 'name' => $name['name']], $names));
        }
    }
}
