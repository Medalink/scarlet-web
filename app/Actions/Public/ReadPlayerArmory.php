<?php

namespace App\Actions\Public;

use App\Actions\Battlenet\ListCatalogNames;
use App\Actions\Battlenet\ResolveCharacters;
use App\Models\BnetCatalog;
use App\Models\BnetCharacter;
use App\Models\BnetCharacterSection;
use App\Models\BnetGuild;
use App\Models\BnetGuildMember;
use App\Models\Character;
use App\Models\RulesetKind;
use App\Support\Battlenet\CatalogKind;
use App\Support\Battlenet\Fact;
use App\Support\Battlenet\Section;
use App\Support\Fights\GearSlot;
use App\Support\NameKind;
use App\Support\PlayerClass;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * What Blizzard's data adds to `/players/{name}` (docs/DESIGN.md, Combat log fights, Fight and player pages): the
 * profile the site holds of the name (head, gear, talents), else the guild roster row of it. The caller has already
 * dropped a hidden name, so nothing here reads one. Null when the site holds neither.
 */
class ReadPlayerArmory
{
    private const array QUALITIES = ['POOR' => 0, 'COMMON' => 1, 'UNCOMMON' => 2, 'RARE' => 3, 'EPIC' => 4, 'LEGENDARY' => 5];

    public function __construct(
        private readonly ResolveCharacters $characters,
        private readonly ListCatalogNames $catalog,
        private readonly ResolveNames $names,
    ) {}

    /**
     * `profile` says whether the head comes from a stored profile (with gear and talents) or from a roster row alone.
     * The keys are name, level, class (the `PlayerClass` value), className, race, faction, ruleset, guild (name, slug,
     * battlenetId, rank), lastLogin, avatar, rosterAt, gear and talents.
     *
     * @return array<string, mixed>|null
     */
    public function handle(string $name): ?array
    {
        $key = Character::keyFor($name);
        $facts = $this->characters->handle([$key])[$key]->facts ?? [];
        $row = isset($facts[Fact::Id->value]) ? $this->held($key, (int) $facts[Fact::Id->value]) : null;
        if ($row !== null) {
            return $this->profile($row, $facts);
        }

        return $this->roster($key);
    }

    private function held(string $key, int $id): ?BnetCharacter
    {
        return BnetCharacter::query()->where('region', (string) config('scarlet.battlenet.region'))->where('name_key', $key)->where('battlenet_id', $id)
            ->first(['id', 'name', 'name_key', 'region', 'battlenet_id']);
    }

    /**
     * @param  array<string, mixed>  $facts
     * @return array<string, mixed>
     */
    private function profile(BnetCharacter $row, array $facts): array
    {
        $level = isset($facts[Fact::Level->value]) ? (int) $facts[Fact::Level->value] : null;
        $class = isset($facts[Fact::Class_->value]) ? (int) $facts[Fact::Class_->value] : null;
        $race = isset($facts[Fact::Race->value]) ? (int) $facts[Fact::Race->value] : null;
        /** @var array{id: int, rank: int|null}|null $guild */
        $guild = $facts[Fact::Guild->value] ?? null;
        /** @var list<int> $trees */
        $trees = $class === null ? [] : BnetCatalog::query()->where('kind', CatalogKind::Specialization->value)->where('parent_id', $class)->pluck('id')->map(fn (mixed $id): int => (int) $id)->values()->all();
        /** @var list<array{int|null, int|null, array<mixed>}> $held */
        $held = $facts[Fact::Talents->value] ?? [];
        /** @var list<array{string, int, string|null, list<int>, list<int>, list<int>}> $gear */
        $gear = $facts[Fact::Gear->value] ?? [];
        $items = array_values(array_unique(array_column($gear, 1)));
        $names = $this->catalog->handle([
            CatalogKind::Item->value => $items,
            CatalogKind::Race->value => $race === null ? [] : [$race],
            CatalogKind::Specialization->value => array_values(array_unique([...$trees, ...array_filter(array_column($held, 0))])),
        ]);
        $playable = $class === null ? null : PlayerClass::fromBattlenet($class);

        return [
            'profile' => true,
            'name' => $row->name,
            'level' => $level,
            'class' => $playable?->value,
            'className' => $playable?->label(),
            'race' => $race === null ? null : ($names[CatalogKind::Race->value][$race] ?? null),
            'faction' => isset($facts[Fact::Faction->value]) ? ucfirst(strtolower((string) $facts[Fact::Faction->value])) : null,
            'ruleset' => isset($facts[Fact::Ruleset->value]) ? RulesetKind::tryFrom((string) $facts[Fact::Ruleset->value])?->label() : null,
            'guild' => $guild === null ? null : $this->guildOf(BnetGuild::query()->where('region', (string) config('scarlet.battlenet.region'))->where('battlenet_id', $guild['id'])->first(), $guild['rank']),
            'lastLogin' => isset($facts[Fact::LastLogin->value]) ? Carbon::parse((string) $facts[Fact::LastLogin->value])->utc() : null,
            'avatar' => $facts[Fact::Art->value]['avatar'] ?? null,
            'rosterAt' => null,
            'gear' => $gear === [] ? null : $this->gear($row, $gear, $names[CatalogKind::Item->value] ?? []),
            'talents' => $held === [] ? null : $this->talents($held, $trees, $names[CatalogKind::Specialization->value] ?? [], $level),
        ];
    }

    /** @return array<string, mixed>|null */
    private function roster(string $key): ?array
    {
        $member = BnetGuildMember::query()->join('bnet_guilds', 'bnet_guilds.id', '=', 'bnet_guild_members.guild_id')
            ->where('bnet_guilds.region', (string) config('scarlet.battlenet.region'))->where('bnet_guild_members.name_key', $key)
            ->first(['bnet_guild_members.*', 'bnet_guilds.name as guild_name', 'bnet_guilds.slug as guild_slug', 'bnet_guilds.battlenet_id as guild_battlenet_id', 'bnet_guilds.roster_at as guild_roster_at']);
        if ($member === null) {
            return null;
        }
        $playable = PlayerClass::fromBattlenet($member->class_id);
        $race = $this->catalog->handle([CatalogKind::Race->value => [$member->race_id]])[CatalogKind::Race->value][$member->race_id] ?? null;
        $at = $member->getAttribute('guild_roster_at');

        return [
            'profile' => false,
            'name' => $member->name,
            'level' => $member->level,
            'class' => $playable?->value,
            'className' => $playable?->label(),
            'race' => $race,
            'faction' => null,
            'ruleset' => null,
            'guild' => ['name' => (string) $member->getAttribute('guild_name'), 'slug' => (string) $member->getAttribute('guild_slug'), 'battlenetId' => (int) $member->getAttribute('guild_battlenet_id'), 'rank' => $member->rank],
            'lastLogin' => null,
            'avatar' => null,
            'rosterAt' => $at === null ? null : Carbon::parse((string) $at)->utc(),
            'gear' => null,
            'talents' => null,
        ];
    }

    /** @return array{name: string, slug: string, rank: int|null}|null */
    private function guildOf(?BnetGuild $guild, ?int $rank): ?array
    {
        return $guild === null ? null : ['name' => $guild->name, 'slug' => $guild->slug, 'battlenetId' => $guild->battlenet_id, 'rank' => $rank];
    }

    /**
     * The equipped items in slot order. Blizzard's equipment states no item level, so a level is the item dictionary's
     * (`items.item_level`, what uploads filled) and an item it lacks has none.
     *
     * @param  list<array{string, int, string|null, list<int>, list<int>, list<int>}>  $gear
     * @param  array<int, string>  $catalogNames
     * @return array{at: Carbon|null, rows: list<array{slot: string, item: int, name: string, quality: int|null, level: int|null}>, average: int|null, counted: int}
     */
    private function gear(BnetCharacter $row, array $gear, array $catalogNames): array
    {
        $ids = array_values(array_unique(array_column($gear, 1)));
        $known = DB::table('items')->whereIn('item_id', $ids)->get(['item_id', 'item_level', 'quality'])->keyBy('item_id');
        $fallback = $this->names->handle(NameKind::Item, array_values(array_diff($ids, array_keys($catalogNames))));
        usort($gear, fn (array $a, array $b): int => $this->order($a[0]) <=> $this->order($b[0]));
        $rows = array_map(fn (array $slot): array => [
            'slot' => $this->slotLabel($slot[0]),
            'item' => $slot[1],
            'name' => $catalogNames[$slot[1]] ?? $fallback[$slot[1]] ?? 'Item '.$slot[1],
            'quality' => self::QUALITIES[(string) $slot[2]] ?? (isset($known[$slot[1]]->quality) ? (int) $known[$slot[1]]->quality : null),
            'level' => isset($known[$slot[1]]->item_level) ? (int) $known[$slot[1]]->item_level : null,
        ], $gear);
        $levels = array_values(array_filter(array_column($rows, 'level'), fn (?int $level): bool => $level !== null));
        $at = BnetCharacterSection::query()->where('character_id', $row->id)->where('section', Section::Equipment->value)->value('fetched_at');

        return [
            'at' => $at === null ? null : Carbon::parse((string) $at)->utc(),
            'rows' => $rows,
            'average' => $levels === [] ? null : (int) round(array_sum($levels) / count($levels)),
            'counted' => count($levels),
        ];
    }

    /**
     * Every tree of the class (the catalog's `parent_id`) and any tree the character holds points in, most points first.
     * A tree the catalog has no name for is left out. The total is the points a level gives (the first at level 10),
     * never less than the points spent.
     *
     * @param  list<array{int|null, int|null, array<mixed>}>  $held
     * @param  list<int>  $trees
     * @param  array<int, string>  $names
     * @return array{trees: list<array{name: string, points: int}>, spent: int, total: int}|null
     */
    private function talents(array $held, array $trees, array $names, ?int $level): ?array
    {
        $points = [];
        foreach ($held as [$spec, $spent]) {
            if ($spec !== null) {
                $points[$spec] = (int) $spent;
            }
        }
        $rows = [];
        foreach (array_unique([...$trees, ...array_keys($points)]) as $id) {
            if (isset($names[$id])) {
                $rows[] = ['name' => $names[$id], 'points' => $points[$id] ?? 0];
            }
        }
        usort($rows, fn (array $a, array $b): int => $b['points'] <=> $a['points'] ?: strcmp($a['name'], $b['name']));
        $spent = array_sum($points);

        return $rows === [] ? null : ['trees' => $rows, 'spent' => $spent, 'total' => max($spent, ($level ?? 0) - 9)];
    }

    private function order(string $type): int
    {
        return $this->slotCase($type)->value ?? 100;
    }

    private function slotLabel(string $type): string
    {
        return $this->slotCase($type)?->label() ?? ucfirst(strtolower(str_replace('_', ' ', $type)));
    }

    /** The slot of a Blizzard slot type: `MAIN_HAND` is the case `MainHand`, `FINGER_1` is `FingerOne`. */
    private function slotCase(string $type): ?GearSlot
    {
        foreach (GearSlot::cases() as $case) {
            $snake = strtoupper((string) preg_replace('/(?<!^)[A-Z]/', '_$0', $case->name));
            if (str_replace(['_ONE', '_TWO'], ['_1', '_2'], $snake) === $type) {
                return $case;
            }
        }

        return null;
    }
}
