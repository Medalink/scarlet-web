<?php

namespace App\Actions\Public;

use App\Support\NameKind;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class DungeonBosses
{
    /** The items listed under a boss. */
    public const int DROPS = 8;

    public function __construct(private readonly BossDrops $drops, private readonly ResolveNames $names) {}

    /**
     * The bosses of one instance with their kills and what each dropped. Bosses come in the order of `$order` (the
     * catalog's game order, matched by name), a catalog boss with no kill recorded still listed with none, and the
     * encounters the catalog does not name after them, most killed first. A kill counts once per
     * {@see BossDrops::GROUP_WINDOW_SECONDS}, as a drop does, so a group's members do not each add one. An encounter is
     * kept when `scarlet.min_characters` characters killed it. `drop_kills` are the kills over every ruleset, which the
     * drops are over, so a rate divides alike.
     *
     * @param  list<string>  $order
     * @param  int|list<int>|null  $rulesetId
     * @return list<array{name: string, encounter_id: int|null, kills: int, characters: int, drop_kills: int, drops: list<array{item_id: int, item: string, quality: int|null, dropped: int, characters: int}>}>
     */
    public function handle(int $instance, array $order, int|array|null $rulesetId): array
    {
        $scoped = $this->kills($instance, $rulesetId);
        $every = $rulesetId === null ? $scoped : $this->kills($instance, null);
        $byName = [];
        foreach ($scoped as $row) {
            $byName[mb_strtolower($row['name'])] ??= $row;
        }
        $listed = [];
        $rows = [];
        foreach ($order as $name) {
            $row = $byName[mb_strtolower($name)] ?? null;
            $listed[$row['encounter_id'] ?? 0] = true;
            $rows[] = $row ?? ['encounter_id' => null, 'name' => $name, 'kills' => 0, 'characters' => 0];
        }
        foreach ($scoped as $row) {
            if (! isset($listed[$row['encounter_id']])) {
                $rows[] = $row;
            }
        }
        $loot = $this->loot(array_values(array_filter(array_column($rows, 'encounter_id'))));

        return array_map(fn (array $row): array => [
            ...$row,
            'drop_kills' => $row['encounter_id'] === null ? 0 : ($every[$row['encounter_id']]['kills'] ?? 0),
            'drops' => $row['encounter_id'] === null ? [] : ($loot[$row['encounter_id']] ?? []),
        ], $rows);
    }

    /**
     * @param  int|list<int>|null  $rulesetId
     * @return array<int, array{encounter_id: int, name: string, kills: int, characters: int}> by encounter id, most killed first
     */
    private function kills(int $instance, int|array|null $rulesetId): array
    {
        $rows = DB::table('boss_kills')
            ->where('counted', true)->where('instance_id', $instance)->whereNotNull('encounter_id')
            ->when(is_int($rulesetId), fn (Builder $query): Builder => $query->where('ruleset_id', $rulesetId))
            ->when(is_array($rulesetId), fn (Builder $query): Builder => $query->whereIn('ruleset_id', $rulesetId))
            ->selectRaw('encounter_id, mode() within group (order by name) as name, count(distinct floor(extract(epoch from at) / ?)) as kills, count(distinct character_id) as characters', [BossDrops::GROUP_WINDOW_SECONDS])
            ->groupBy('encounter_id')
            ->havingRaw('count(distinct character_id) >= ?', [(int) config('scarlet.min_characters')])
            ->orderByRaw('count(distinct floor(extract(epoch from at) / ?)) desc', [BossDrops::GROUP_WINDOW_SECONDS])->orderBy('encounter_id')
            ->get();
        $answer = [];
        foreach ($rows as $row) {
            $answer[(int) $row->encounter_id] = ['encounter_id' => (int) $row->encounter_id, 'name' => (string) ($row->name ?? 'Encounter '.$row->encounter_id), 'kills' => (int) $row->kills, 'characters' => (int) $row->characters];
        }

        return $answer;
    }

    /**
     * @param  list<int>  $encounters
     * @return array<int, list<array{item_id: int, item: string, quality: int|null, dropped: int, characters: int}>>
     */
    private function loot(array $encounters): array
    {
        $drops = [];
        foreach ($encounters as $encounter) {
            $drops[$encounter] = $this->drops->handle(null, $encounter, self::DROPS);
        }
        $ids = array_values(array_unique(array_merge([], ...array_map(fn (array $rows): array => array_column($rows, 'item_id'), $drops))));
        $names = $ids === [] ? [] : $this->names->handle(NameKind::Item, $ids);
        $quality = $ids === [] ? [] : DB::table('items')->whereIn('item_id', $ids)->pluck('quality', 'item_id')->all();

        return array_map(fn (array $rows): array => array_map(fn (array $row): array => [
            'item_id' => $row['item_id'], 'item' => $names[$row['item_id']] ?? 'Item '.$row['item_id'],
            'quality' => isset($quality[$row['item_id']]) ? (int) $quality[$row['item_id']] : null,
            'dropped' => $row['dropped'], 'characters' => $row['characters'],
        ], $rows), $drops);
    }
}
