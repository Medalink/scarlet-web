<?php

namespace App\Actions\Public;

use App\Actions\Battlenet\ListCatalogNames;
use App\Actions\Battlenet\ResolveCharacters;
use App\Models\BnetCharacter;
use App\Models\BnetCharacterSection;
use App\Models\BnetGuild;
use App\Models\Character;
use App\Support\Battlenet\CatalogKind;
use App\Support\Battlenet\Fact;
use App\Support\Battlenet\Section;
use App\Support\GearSlot;
use App\Support\HiddenPlayers;
use Illuminate\Support\Carbon;

/**
 * What Blizzard's stored profile adds to `/c/{name}` (docs/DESIGN.md, Battle.net game data, Blizzard's modules on
 * `/c/{name}`): the head's render, guild and last login, and the modules' figures, read from the stored sections the way
 * `ReadPlayerArmory` reads the head of a player page. Null for a hidden name and for a name with no stored profile. A
 * module whose section is not stored is null; a name the catalog lacks leaves its row out.
 */
class ReadCharacterArmory
{
    public const int STAT_QUESTS = 98;

    public const int STAT_KILLS = 107;

    public const int STAT_DEATHS = 60;

    public function __construct(
        private readonly ResolveCharacters $characters,
        private readonly ListCatalogNames $catalog,
        private readonly HiddenPlayers $hidden,
    ) {}

    /**
     * `professions` carry the skill and maximum of the highest tier and the recipes of all tiers; `reputations` carry
     * Blizzard's tier (0 is Hated) with the progress inside it; `titles` the count held and the active title as Blizzard
     * names it.
     *
     * @return array{render: string|null, guild: array{name: string, slug: string, battlenetId: int, rank: int|null}|null, lastLogin: Carbon|null, points: int|null, count: int|null, professions: list<array{name: string, skill: int|null, max: int|null, recipes: int}>|null, reputations: list<array{name: string, tier: int, value: int|null, max: int|null}>|null, mounts: int|null, pets: int|null, toys: int|null, titles: array{count: int, active: string|null}|null, durability: array<int, array{item: int, durability: int}>}|null
     */
    public function handle(string $name): ?array
    {
        if ($this->hidden->hides($name)) {
            return null;
        }
        $key = Character::keyFor($name);
        $facts = $this->characters->handle([$key])[$key]->facts ?? [];
        $row = isset($facts[Fact::Id->value]) ? $this->held($key, (int) $facts[Fact::Id->value]) : null;
        if ($row === null) {
            return null;
        }
        $sections = $this->sections($row);
        /** @var array{id: int, rank: int|null}|null $guild */
        $guild = $facts[Fact::Guild->value] ?? null;
        $achievements = $sections[Section::Achievements->value]['body'] ?? null;
        $done = $achievements === null ? [] : $achievements['done'] ?? [];
        $professions = $sections[Section::Professions->value]['body'] ?? null;
        /** @var list<array{id: int, tier: int, value: int|null, max: int|null}>|null $reputations */
        $reputations = $sections[Section::Reputations->value]['body'] ?? null;
        /** @var list<array<string, mixed>> $equipment */
        $equipment = $sections[Section::Equipment->value]['body'] ?? [];
        $titles = $sections[Section::Titles->value]['body'] ?? null;
        $names = $this->catalog->handle([
            CatalogKind::Profession->value => $professions === null ? [] : array_column([...$professions['primaries'] ?? [], ...$professions['secondaries'] ?? []], 'id'),
            CatalogKind::Reputation->value => $reputations === null ? [] : array_column($reputations, 'id'),
            CatalogKind::Title->value => $titles === null ? [] : array_filter([$titles['active'] ?? null]),
        ]);

        return [
            'render' => $facts[Fact::Art->value]['main'] ?? null,
            'guild' => $guild === null ? null : $this->guildOf(BnetGuild::query()->where('region', (string) config('scarlet.battlenet.region'))->where('battlenet_id', $guild['id'])->first(), $guild['rank']),
            'lastLogin' => isset($facts[Fact::LastLogin->value]) ? Carbon::parse((string) $facts[Fact::LastLogin->value])->utc() : null,
            'points' => $achievements === null ? null : (int) $achievements['points'],
            'count' => $achievements === null ? null : (int) ($achievements['count'] ?? count($done)),
            'professions' => $professions === null ? null : $this->professions($professions, $names[CatalogKind::Profession->value] ?? []),
            'reputations' => $reputations === null ? null : $this->reputations($reputations, $names[CatalogKind::Reputation->value] ?? []),
            'mounts' => isset($sections[Section::Mounts->value]) ? count($sections[Section::Mounts->value]['body']) : null,
            'pets' => isset($sections[Section::Pets->value]) ? count($sections[Section::Pets->value]['body']['pets'] ?? []) : null,
            'toys' => isset($sections[Section::Toys->value]) ? count($sections[Section::Toys->value]['body']) : null,
            'titles' => $titles === null ? null : ['count' => count($titles['ids'] ?? []), 'active' => ($titles['active'] ?? null) === null ? null : ($names[CatalogKind::Title->value][$titles['active']] ?? null)],
            'durability' => $this->durability($equipment),
        ];
    }

    private function held(string $key, int $id): ?BnetCharacter
    {
        return BnetCharacter::query()->where('region', (string) config('scarlet.battlenet.region'))->where('name_key', $key)->where('battlenet_id', $id)
            ->first(['id', 'name_key', 'region', 'battlenet_id']);
    }

    /** @return array<int, array{body: array<mixed>, at: Carbon}> */
    private function sections(BnetCharacter $row): array
    {
        $sections = [];
        $read = [Section::Equipment, Section::Achievements, Section::Professions, Section::Reputations, Section::Titles, Section::Mounts, Section::Pets, Section::Toys];
        foreach (BnetCharacterSection::query()->where('character_id', $row->id)->whereIn('section', array_map(fn (Section $section): int => $section->value, $read))->get(['section', 'body', 'fetched_at']) as $section) {
            $sections[$section->section] = ['body' => $section->body, 'at' => $section->fetched_at->utc()];
        }

        return $sections;
    }

    /** @return array{name: string, slug: string, battlenetId: int, rank: int|null}|null */
    private function guildOf(?BnetGuild $guild, ?int $rank): ?array
    {
        return $guild === null ? null : ['name' => $guild->name, 'slug' => $guild->slug, 'battlenetId' => $guild->battlenet_id, 'rank' => $rank];
    }

    /**
     * @param  array<string, mixed>  $body
     * @param  array<int, string>  $names
     * @return list<array{name: string, skill: int|null, max: int|null, recipes: int}>
     */
    private function professions(array $body, array $names): array
    {
        $rows = [];
        foreach ([...($body['primaries'] ?? []), ...($body['secondaries'] ?? [])] as $profession) {
            if (! isset($names[$profession['id']])) {
                continue;
            }
            $top = null;
            $recipes = 0;
            foreach ($profession['tiers'] as $tier) {
                $recipes += count($tier['recipes'] ?? []);
                $top = $top === null || ($tier['max'] ?? 0) > ($top['max'] ?? 0) ? $tier : $top;
            }
            $rows[] = ['name' => $names[$profession['id']], 'skill' => $top['skill'] ?? null, 'max' => $top['max'] ?? null, 'recipes' => $recipes];
        }

        return $rows;
    }

    /**
     * @param  list<array{id: int, tier: int, value: int|null, max: int|null}>  $body
     * @param  array<int, string>  $names
     * @return list<array{name: string, tier: int, value: int|null, max: int|null}>
     */
    private function reputations(array $body, array $names): array
    {
        $rows = [];
        foreach ($body as $row) {
            if (isset($names[$row['id']])) {
                $rows[] = ['name' => $names[$row['id']], 'tier' => $row['tier'], 'value' => $row['value'], 'max' => $row['max']];
            }
        }

        return $rows;
    }

    /**
     * @param  list<array<string, mixed>>  $equipment
     * @return array<int, array{item: int, durability: int}> the item and durability Blizzard states for a slot, by `GearSlot` value
     */
    private function durability(array $equipment): array
    {
        $held = [];
        foreach ($equipment as $item) {
            $slot = GearSlot::fromBattlenet((string) $item['slot']);
            if ($slot !== null && isset($item['durability'])) {
                $held[$slot->value] = ['item' => (int) $item['item'], 'durability' => (int) $item['durability']];
            }
        }

        return $held;
    }
}
