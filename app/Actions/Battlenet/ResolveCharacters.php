<?php

namespace App\Actions\Battlenet;

use App\Models\BnetCharacter;
use App\Models\BnetCharacterSection;
use App\Models\BnetGuildMember;
use App\Models\CharacterClaim;
use App\Models\RulesetKind;
use App\Support\Battlenet\Body;
use App\Support\Battlenet\Fact;
use App\Support\Battlenet\FactSource;
use App\Support\Battlenet\Render;
use App\Support\Battlenet\ResolvedCharacter;
use App\Support\Battlenet\SectionFacts;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as Rows;

class ResolveCharacters
{
    /**
     * What the site holds of each name, one query for each table and none for a name. A name whose claim is hidden is
     * not in the answer. Blizzard's facts are served only when the stored profile is the character the site expects
     * under the name: `expect_id` (a combat log GUID), else the claim's Battle.net id, else any profile. A name that
     * changed hands is left with the facts of its claim.
     *
     * @param  list<string>  $nameKeys
     * @return array<string, ResolvedCharacter> by name key
     */
    public function handle(array $nameKeys): array
    {
        $keys = array_values(array_unique($nameKeys));
        if ($keys === []) {
            return [];
        }
        $hidden = CharacterClaim::query()->where('hidden', true)->whereIn('name_key', $keys)->pluck('name_key')->all();
        $keys = array_values(array_diff($keys, $hidden));
        $claims = CharacterClaim::query()->whereIn('name_key', $keys)->get(['name_key', 'battlenet_id', 'profile'])->keyBy('name_key');
        $held = $this->held($keys, $claims);
        $bodies = $this->bodies($held);
        $guilds = $this->guilds($keys);

        $resolved = [];
        foreach ($keys as $key) {
            $row = $held->get($key);
            $candidates = [FactSource::Claim->value => self::fromClaim($claims->get($key))];
            if ($row !== null) {
                $candidates[FactSource::Battlenet->value] = self::fromProfile($row, $bodies[$row->id] ?? [], $guilds[$key] ?? null);
            }
            $resolved[$key] = self::pick($candidates);
        }

        return $resolved;
    }

    /**
     * @param  list<string>  $keys
     * @param  Collection<string, CharacterClaim>  $claims
     * @return Rows<string, BnetCharacter>
     */
    private function held(array $keys, Collection $claims): Rows
    {
        return BnetCharacter::query()->where('region', (string) config('scarlet.battlenet.region'))->whereIn('name_key', $keys)->whereNotNull('battlenet_id')->get()
            ->filter(function (BnetCharacter $row) use ($claims): bool {
                $expected = $row->expect_id ?? $claims->get($row->name_key)?->battlenet_id;

                return $expected === null || (int) $expected === $row->battlenet_id;
            })
            ->keyBy('name_key');
    }

    /**
     * @param  Rows<string, BnetCharacter>  $held
     * @return array<int, array<int, array<mixed>>> the stored bodies by character id and section
     */
    private function bodies(Rows $held): array
    {
        $bodies = [];
        foreach (BnetCharacterSection::query()->whereIn('character_id', $held->pluck('id')->all())->get(['character_id', 'section', 'body']) as $section) {
            $bodies[$section->character_id][$section->section] = $section->body;
        }

        return $bodies;
    }

    /**
     * @param  list<string>  $keys
     * @return array<string, array{id: int, rank: int|null}> the guild of each name, by name key
     */
    private function guilds(array $keys): array
    {
        $guilds = [];
        $rows = BnetGuildMember::query()->join('bnet_guilds', 'bnet_guilds.id', '=', 'bnet_guild_members.guild_id')
            ->where('bnet_guilds.region', (string) config('scarlet.battlenet.region'))->whereIn('bnet_guild_members.name_key', $keys)
            ->get(['bnet_guild_members.name_key', 'bnet_guild_members.rank', 'bnet_guilds.battlenet_id as guild_battlenet_id']);
        foreach ($rows as $row) {
            $guilds[$row->name_key] = ['id' => (int) $row->getAttribute('guild_battlenet_id'), 'rank' => $row->rank];
        }

        return $guilds;
    }

    /**
     * @param  array<int, array<mixed>>  $bodies
     * @param  array{id: int, rank: int|null}|null  $guild
     * @return array<string, mixed>
     */
    private static function fromProfile(BnetCharacter $row, array $bodies, ?array $guild): array
    {
        $art = array_filter([
            'main' => self::renderPath($row->main_file),
            'avatar' => self::renderPath($row->avatar_file),
        ]);

        return [
            Fact::Id->value => $row->battlenet_id,
            Fact::Level->value => $row->level,
            Fact::Class_->value => $row->class_id,
            Fact::Race->value => $row->race_id,
            Fact::Faction->value => $row->faction,
            Fact::Gender->value => $row->gender,
            Fact::Ruleset->value => $row->ruleset_id === null ? null : RulesetKind::fromBattlenet($row->ruleset_id)?->value,
            Fact::Points->value => $row->achievement_points,
            Fact::LastLogin->value => $row->last_login_at?->utc()->format('Y-m-d\TH:i:s\Z'),
            Fact::Guild->value => $guild,
            Fact::Art->value => $art,
            ...SectionFacts::of($bodies),
        ];
    }

    /** @return array<string, mixed> */
    private static function fromClaim(?CharacterClaim $claim): array
    {
        $profile = $claim->profile ?? [];
        $ruleset = Body::at($profile, 'ruleset', 'id');
        $faction = Body::at($profile, 'faction', 'type');
        $gender = Body::at($profile, 'gender', 'type');

        return [
            Fact::Class_->value => Body::at($profile, 'playable_class', 'id'),
            Fact::Race->value => Body::at($profile, 'playable_race', 'id'),
            Fact::Faction->value => is_string($faction) ? mb_strtolower($faction) : null,
            Fact::Gender->value => is_string($gender) ? mb_strtolower($gender) : null,
            Fact::Ruleset->value => is_int($ruleset) ? RulesetKind::fromBattlenet($ruleset)?->value : null,
        ];
    }

    /** @param  array<string, array<string, mixed>>  $candidates the facts of each source, by source */
    private static function pick(array $candidates): ResolvedCharacter
    {
        $facts = [];
        $src = [];
        foreach (Fact::cases() as $fact) {
            foreach ($fact->order() as $source) {
                $value = $candidates[$source->value][$fact->value] ?? null;
                if ($value === null || $value === '' || $value === []) {
                    continue;
                }
                $facts[$fact->value] = $value;
                $src[$fact->value] = $source->value;
                break;
            }
        }

        return new ResolvedCharacter($facts, $src);
    }

    private static function renderPath(?string $file): ?string
    {
        return $file === null || preg_match('/^'.Render::FILE.'$/', $file) !== 1 ? null : route('game-art.render', ['file' => $file], false);
    }
}
