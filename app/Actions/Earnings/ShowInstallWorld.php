<?php

namespace App\Actions\Earnings;

use App\Support\KillerKind;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use stdClass;

class ShowInstallWorld
{
    private const int DAYS = 7;

    private const int FRESH_SECONDS = 900;

    private const int STALE_SECONDS = 900;

    private const int MIN_ZONE = 3;

    private const int MIN_CELL = 3;

    private const int MIN_KILLER = 2;

    private const int MOST_CELLS = 8;

    private const int MOST_KILLERS = 5;

    private const string BRACKET = '(level / 10) * 10';

    private const string CELL = 'least(y / 500, 19) * 20 + least(x / 500, 19)';

    /**
     * Community lethality of the level brackets as the JSON body the app reads (docs/DESIGN.md, World lethality):
     * counted player deaths of the last 7 UTC days that are over each minimum, by zone, cell and creature killer. Each
     * bracket is kept for 15 minutes, then served for up to 15 more while one request builds it again.
     *
     * @param  list<int>  $brackets  lowest first, each a multiple of 10 from 0 to 60
     */
    public function handle(array $brackets): string
    {
        return json_encode([
            'days' => self::DAYS,
            'brackets' => array_map($this->kept(...), $brackets),
        ], JSON_THROW_ON_ERROR);
    }

    /** @return array{bracket: int, zones: list<array<string, mixed>>, npcs: list<array{npc: int, n: int, spell: int}>} */
    private function kept(int $bracket): array
    {
        /** @var array{bracket: int, zones: list<array<string, mixed>>, npcs: list<array{npc: int, n: int, spell: int}>} */
        return Cache::flexible(self::key($bracket), [self::FRESH_SECONDS, self::STALE_SECONDS], fn (): array => self::bracket($bracket, $this->read([$bracket])));
    }

    private static function key(int $bracket): string
    {
        return 'world-lethality:'.$bracket;
    }

    /**
     * @param  array{zones: array<int, array<int, int>>, cells: array<int, array<int, array<int, int>>>, killers: array<int, array<int, array<int, int>>>, npcs: array<int, array<int, int>>, spells: array<int, array<int, int>>}  $read
     * @return array{bracket: int, zones: list<array<string, mixed>>, npcs: list<array{npc: int, n: int, spell: int}>}
     */
    private static function bracket(int $bracket, array $read): array
    {
        $zones = [];
        foreach ($read['zones'][$bracket] ?? [] as $map => $deaths) {
            $zones[] = [
                'map' => $map,
                'deaths' => $deaths,
                'cells' => self::top($read['cells'][$bracket][$map] ?? [], self::MOST_CELLS),
                'killers' => self::top($read['killers'][$bracket][$map] ?? [], self::MOST_KILLERS),
            ];
        }
        usort($zones, fn (array $a, array $b): int => [$b['deaths'], $a['map']] <=> [$a['deaths'], $b['map']]);
        $npcs = [];
        foreach ($read['npcs'][$bracket] ?? [] as $npc => $n) {
            $npcs[] = ['npc' => $npc, 'n' => $n, 'spell' => $read['spells'][$bracket][$npc] ?? 0];
        }

        return ['bracket' => $bracket, 'zones' => $zones, 'npcs' => $npcs];
    }

    /**
     * The `[id, n]` pairs with the most deaths, then the lowest id.
     *
     * @param  array<int, int>  $counts  n by id
     * @return list<array{int, int}>
     */
    private static function top(array $counts, int $most): array
    {
        $pairs = [];
        foreach ($counts as $id => $n) {
            $pairs[] = [$id, $n];
        }
        usort($pairs, fn (array $a, array $b): int => [$b[1], $a[0]] <=> [$a[1], $b[0]]);

        return array_slice($pairs, 0, $most);
    }

    /**
     * Every group over its minimum for all the brackets, in a few grouped reads of `deaths`: the zone's deaths, the
     * cells that have a position, the creatures that killed in a zone, the creatures that killed in the bracket and
     * the spell of each creature's most frequent killing blow, a blow with no spell (melee) counted as spell 0.
     *
     * @param  list<int>  $brackets
     * @return array{zones: array<int, array<int, int>>, cells: array<int, array<int, array<int, int>>>, killers: array<int, array<int, array<int, int>>>, npcs: array<int, array<int, int>>, spells: array<int, array<int, int>>}
     */
    private function read(array $brackets): array
    {
        $zones = $cells = $killers = $npcs = $spells = [];
        foreach ($this->groups($brackets, 'map_id', 'map_id', self::MIN_ZONE) as $row) {
            $zones[(int) $row->bracket][(int) $row->map_id] = (int) $row->n;
        }
        $positioned = fn (Builder $query): Builder => $query->whereBetween('x', [0, 10000])->whereBetween('y', [0, 10000]);
        foreach ($this->groups($brackets, 'map_id, '.self::CELL.' as cell', 'map_id, cell', self::MIN_CELL, $positioned) as $row) {
            $cells[(int) $row->bracket][(int) $row->map_id][(int) $row->cell] = (int) $row->n;
        }
        $byCreature = fn (Builder $query): Builder => $query->where('killer_kind', KillerKind::Creature->value)->whereNotNull('killer_npc_id');
        foreach ($this->groups($brackets, 'map_id, killer_npc_id', 'map_id, killer_npc_id', self::MIN_KILLER, $byCreature) as $row) {
            $killers[(int) $row->bracket][(int) $row->map_id][(int) $row->killer_npc_id] = (int) $row->n;
        }
        foreach ($this->groups($brackets, 'killer_npc_id', 'killer_npc_id', self::MIN_KILLER, $byCreature) as $row) {
            $npcs[(int) $row->bracket][(int) $row->killer_npc_id] = (int) $row->n;
        }
        $best = [];
        foreach ($this->groups($brackets, 'killer_npc_id, coalesce(spell_id, 0) as spell', 'killer_npc_id, coalesce(spell_id, 0)', 1, $byCreature) as $row) {
            $key = (int) $row->bracket.':'.(int) $row->killer_npc_id;
            if (! isset($best[$key]) || (int) $row->n > $best[$key][0]) {
                $best[$key] = [(int) $row->n, (int) $row->spell];
            }
        }
        foreach ($best as $key => [, $spell]) {
            [$bracket, $npc] = array_map('intval', explode(':', (string) $key));
            $spells[$bracket][$npc] = $spell;
        }

        return ['zones' => $zones, 'cells' => $cells, 'killers' => $killers, 'npcs' => $npcs, 'spells' => $spells];
    }

    /**
     * Counted deaths with a level and a map in the last 7 UTC days, grouped by bracket and `$group`, of the groups of at
     * least `$least` characters (and `scarlet.min_characters` when that is more), each with its count of deaths, ordered
     * so that a tie always falls the same way (the lowest spell first). `$columns` and `$group` are literal SQL of this
     * class: raw because the bracket, the cell and the spell are expressions of columns.
     *
     * @param  list<int>  $brackets
     * @param  literal-string  $columns
     * @param  literal-string  $group
     * @param  (callable(Builder): Builder)|null  $narrow
     * @return iterable<stdClass>
     */
    private function groups(array $brackets, string $columns, string $group, int $least, ?callable $narrow = null): iterable
    {
        $query = DB::table('deaths')
            ->where('counted', true)->whereNotNull('level')->whereNotNull('map_id')
            ->where('at', '>=', now()->utc()->startOfDay()->subDays(self::DAYS - 1))
            ->whereIn(new Expression(self::BRACKET), $brackets);
        if ($narrow !== null) {
            $query = $narrow($query);
        }

        return $query
            ->selectRaw(self::BRACKET.' as bracket')->selectRaw($columns)->selectRaw('count(*) as n')
            ->groupByRaw(self::BRACKET)->groupByRaw($group)
            ->havingRaw('count(distinct character_id) >= greatest(?::int, ?::int)', [$least, (int) config('scarlet.min_characters')])
            ->orderByRaw(self::BRACKET)->orderByRaw($group)
            ->get();
    }
}
