<?php

namespace App\Actions\Public;

use App\Actions\Battlenet\ListCatalogNames;
use App\Models\BnetGuild;
use App\Models\BnetGuildMember;
use App\Models\Character;
use App\Models\CharacterClaim;
use App\Models\RulesetKind;
use App\Support\Battlenet\CatalogKind;
use App\Support\GuildSort;
use App\Support\PlayerClass;
use Illuminate\Support\Carbon;

class ShowGuild
{
    public const int PER_PAGE = 50;

    public function __construct(private readonly ListCatalogNames $catalog) {}

    /**
     * What `/guilds/{slug}` shows (docs/DESIGN.md, Battle.net game data, Guilds): the stored guild of the region whose id the
     * address ends in, the members its roster stored without the names their players hid, the class counts of all of them and
     * one page of them sorted and filtered by class. A member's `scarlet` is the name of its public Scarlet character. Null for
     * an id no stored guild of the region has.
     *
     * @return array{guild: array{segment: string, name: string, faction: string|null, ruleset: string|null, roster_at: Carbon|null}, members: int, cap: int, public: int, classes: array<string, int>, shown: int, page: int, rows: list<array{name: string, level: int, class: PlayerClass|null, race: string|null, rank: int|null, scarlet: string|null}>}|null
     */
    public function handle(string $segment, GuildSort $sort, bool $descending, ?PlayerClass $class, int $page): ?array
    {
        $id = BnetGuild::idOfSegment($segment);
        $guild = $id === null ? null : BnetGuild::query()->where('region', (string) config('scarlet.battlenet.region'))->where('battlenet_id', $id)->first();
        if ($guild === null) {
            return null;
        }
        $stored = BnetGuildMember::query()->where('guild_id', $guild->id)
            ->whereNotIn('name_key', CharacterClaim::query()->where('hidden', true)->select('name_key'))
            ->get(['name_key', 'name', 'level', 'class_id', 'race_id', 'rank']);
        $public = $stored->isEmpty() ? [] : Character::query()->where('is_public', true)
            ->whereIn('name_key', BnetGuildMember::query()->where('guild_id', $guild->id)->select('name_key'))->pluck('name', 'name_key')->all();
        $races = $this->catalog->handle([CatalogKind::Race->value => array_values(array_map(fn (BnetGuildMember $member): int => $member->race_id, $stored->all()))])[CatalogKind::Race->value] ?? [];
        $members = $stored->map(fn (BnetGuildMember $member): array => [
            'name' => $member->name,
            'level' => $member->level,
            'class' => PlayerClass::fromBattlenet($member->class_id),
            'race' => $races[$member->race_id] ?? null,
            'rank' => $member->rank,
            'scarlet' => isset($public[$member->name_key]) ? (string) $public[$member->name_key] : null,
        ])->all();
        $members = array_values($members);
        $listed = $class === null ? $members : array_values(array_filter($members, fn (array $member): bool => $member['class'] === $class));
        usort($listed, fn (array $a, array $b): int => $this->order($sort, $descending, $a, $b));
        $pages = max(1, (int) ceil(count($listed) / self::PER_PAGE));
        $page = min($page, $pages);

        return [
            'guild' => [
                'segment' => BnetGuild::segment($guild->battlenet_id, $guild->slug),
                'name' => $guild->name,
                'faction' => $guild->faction,
                'ruleset' => $guild->ruleset_id === null ? null : RulesetKind::fromBattlenet($guild->ruleset_id)?->label(),
                'roster_at' => $guild->roster_at,
            ],
            'members' => count($members),
            'cap' => count(array_filter($members, fn (array $member): bool => $member['level'] >= 60)),
            'public' => count(array_filter($members, fn (array $member): bool => $member['scarlet'] !== null)),
            'classes' => $this->classes($members),
            'shown' => count($listed),
            'page' => $page,
            'rows' => array_slice($listed, ($page - 1) * self::PER_PAGE, self::PER_PAGE),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $members
     * @return array<string, int> the members of each class, the largest first
     */
    private function classes(array $members): array
    {
        $pairs = [];
        foreach (array_count_values(array_map(fn (array $member): string => $member['class'] instanceof PlayerClass ? $member['class']->value : '', $members)) as $class => $count) {
            if ($class !== '') {
                $pairs[] = [(string) $class, $count];
            }
        }
        usort($pairs, fn (array $a, array $b): int => [$b[1], $a[0]] <=> [$a[1], $b[0]]);

        return array_column($pairs, 1, 0);
    }

    /**
     * @param  array<string, mixed>  $a
     * @param  array<string, mixed>  $b
     */
    private function order(GuildSort $sort, bool $descending, array $a, array $b): int
    {
        $order = $this->value($sort, $a) <=> $this->value($sort, $b);
        $order = $descending ? -$order : $order;
        if ($order === 0 && $sort === GuildSort::Rank) {
            $order = $b['level'] <=> $a['level'];
        }

        return $order !== 0 ? $order : strcasecmp($a['name'], $b['name']);
    }

    /** @param  array<string, mixed>  $member */
    private function value(GuildSort $sort, array $member): int|string
    {
        return match ($sort) {
            GuildSort::Name => mb_strtolower($member['name']),
            GuildSort::Level => $member['level'],
            GuildSort::Class_ => $member['class']?->label() ?? '',
            GuildSort::Race => $member['race'] ?? '',
            GuildSort::Rank => $member['rank'] ?? PHP_INT_MAX,
        };
    }
}
