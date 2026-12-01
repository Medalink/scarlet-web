<?php

namespace App\Actions\Public;

use App\Models\Character;
use App\Support\KillerKind;
use App\Support\KillerRows;
use App\Support\NameKind;
use App\Support\PlayerClass;
use App\Support\RollupRead;
use Illuminate\Support\Facades\DB;

class HardcoreKillers
{
    /** Killers listed. */
    public const int SHOWN = 5;

    /** Levels a list covers, from the one asked. */
    public const int SPAN = 5;

    /** The kind of a row whose killer is the world's own cause, such as falling. */
    public const string WORLD = 'w';

    /** Rows read before players merge into one and the list is cut. */
    private const int READ = 100;

    public function __construct(private readonly RollupRead $read, private readonly ListRulesets $rulesets) {}

    /**
     * What killed the uploaders' hardcore characters of a class (all classes without one) at levels `$level` to
     * `$level + SPAN - 1`, 59 at most: the killing blows of counted deaths in hardcore sessions that carry a level,
     * grouped by creature, with the world's own causes by name and every player as one. `npc_id` is the creature's id
     * when the dictionary names it.
     *
     * @return array{from: int, to: int, rows: list<array{kind: string, killer: string, npc_id: int|null, deaths: int, characters: int}>}
     */
    public function handle(?PlayerClass $class, int $level): array
    {
        $to = min($level + self::SPAN - 1, HardcoreLifeTable::LAST);
        $ids = array_values(array_map(fn (array $ruleset): int => $ruleset['id'], array_filter($this->rulesets->handle(), fn (array $ruleset): bool => $ruleset['hardcore'])));
        if ($ids === []) {
            return ['from' => $level, 'to' => $to, 'rows' => []];
        }

        $query = $this->read->table('deaths', $ids)
            ->where('counted', true)
            ->whereBetween('level', [$level, $to])
            ->where(fn ($inner) => $inner->whereNotNull('killer')->orWhereNotNull('environmental_type'))
            ->when($class !== null, fn ($inner) => $inner->whereIn('character_id', Character::query()->where('class', $class?->value)->select('id')))
            ->selectRaw('case when environmental_type is not null then ? when killer_kind = ? then ? else coalesce(killer_kind, ?) end as kind, case when environmental_type is not null then initcap(environmental_type) when killer_kind = ? then ? else killer end as killer, count(*) as deaths, count(distinct character_id) as characters', [self::WORLD, KillerKind::Player->value, KillerKind::Player->value, KillerKind::Creature->value, KillerKind::Player->value, ResolvePlayerName::UNKNOWN])
            ->groupByRaw('1, 2')
            ->orderByRaw('count(*) desc')
            ->orderByRaw('2')
            ->limit(self::READ);
        $rows = array_slice(KillerRows::shown(array_map(fn (array $row): array => [...$row, 'npc_id' => null], $this->read->rows($query))), 0, self::SHOWN);
        $npcs = $this->npcs(array_map(fn (array $row): string => $row['killer'], $rows));

        return [
            'from' => $level,
            'to' => $to,
            'rows' => array_map(fn (array $row): array => [
                'kind' => (string) $row['kind'],
                'killer' => (string) $row['killer'],
                'npc_id' => $row['kind'] === KillerKind::Creature->value ? ($npcs[$row['killer']] ?? null) : null,
                'deaths' => (int) $row['deaths'],
                'characters' => (int) $row['characters'],
            ], $rows),
        ];
    }

    /**
     * @param  list<string>  $names
     * @return array<string, int> the creature id of each name the dictionary knows, the most voted one
     */
    private function npcs(array $names): array
    {
        if ($names === []) {
            return [];
        }
        $ids = [];
        foreach (DB::table('names')->where('kind', NameKind::Npc->value)->whereIn('name', $names)->orderBy('votes')->get(['id', 'name']) as $row) {
            $ids[(string) $row->name] = (int) $row->id;
        }

        return $ids;
    }
}
