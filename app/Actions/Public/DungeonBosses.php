<?php

namespace App\Actions\Public;

use App\Support\MergedRuns;
use App\Support\NameKind;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class DungeonBosses
{
    /** The items listed under a boss. */
    public const int DROPS = 8;

    /** Wipes of one encounter this close are one lost fight seen by a group's members. */
    public const int WIPE_WINDOW_SECONDS = 60;

    public function __construct(private readonly BossDrops $drops, private readonly ResolveNames $names) {}

    /**
     * The bosses of one instance with their kills and what each dropped. Bosses come in the order of `$order` (the
     * catalog's game order, matched by name), a catalog boss with no kill recorded still listed with none, and the
     * encounters the catalog does not name after them, by `median_at_s`. A kill counts once per
     * {@see BossDrops::GROUP_WINDOW_SECONDS}, as a drop does, so a group's members do not each add one. An encounter is
     * kept when `scarlet.min_characters` characters killed it. `drop_kills` are the kills over every ruleset, which the
     * drops are over, so a rate divides alike. `wipes` are the lost fights of the encounter and `median_ms` the middle
     * fight time of its kills. A catalog boss is matched to an encounter by the name the kills carry, a name the decoder
     * fills from the encounter id; an encounter only wiped on is listed too, by the name of its wipes.
     *
     * `median_at_s` is the middle of the seconds from a run's entry to its first kill of the encounter, over the merged
     * runs ({@see MergedRuns}), which is the order the bosses fall in, and `median_progress` the middle share of the run
     * (entry to last leave) gone by at that kill, in thousandths. Catalog bosses keep the catalog's order; the
     * encounters the catalog does not name are ordered by it, those without one last. With `$wing`, the kills and wipes
     * are those inside runs of that wing, and a boss with neither is left out unless no boss has any.
     *
     * @param  list<string>  $order
     * @param  int|list<int>|null  $rulesetId
     * @return list<array{name: string, encounter_id: int|null, kills: int, characters: int, median_ms: int|null, median_at_s: int|null, median_progress: int|null, wipes: int, drop_kills: int, drops: list<array{item_id: int, item: string, quality: int|null, dropped: int, drops: int, characters: int}>}>
     */
    public function handle(int $instance, array $order, int|array|null $rulesetId, ?string $wing = null, bool $withLoot = true): array
    {
        $scoped = $this->kills($instance, $rulesetId, $wing);
        $every = ! $withLoot || ($rulesetId === null && $wing === null) ? $scoped : $this->kills($instance, null, null);
        $wiped = $this->wipes($instance, $rulesetId, $wing);
        $at = $this->offsets($instance, $rulesetId, $wing);
        $byName = [];
        foreach ($scoped as $row) {
            $byName[mb_strtolower($row['name'])] ??= $row;
        }
        $wipedAs = [];
        foreach ($wiped as $encounter => $wipe) {
            if ($wipe['name'] !== null) {
                $wipedAs[mb_strtolower($wipe['name'])] ??= $encounter;
            }
        }
        $listed = [];
        $rows = [];
        foreach ($order as $name) {
            $row = $byName[mb_strtolower($name)] ?? null;
            $encounter = $row['encounter_id'] ?? $wipedAs[mb_strtolower($name)] ?? null;
            if ($encounter !== null && isset($listed[$encounter])) {
                continue;
            }
            $listed[$encounter ?? 0] = true;
            $rows[] = $row ?? ['encounter_id' => $encounter, 'name' => $name, 'kills' => 0, 'characters' => 0, 'median_ms' => null, 'median_at_s' => null];
        }
        $rest = [];
        foreach ($scoped as $row) {
            if (! isset($listed[$row['encounter_id']])) {
                $listed[$row['encounter_id']] = true;
                $rest[] = $row;
            }
        }
        usort($rest, fn (array $a, array $b): int => ($at[$a['encounter_id']]['seconds'] ?? PHP_INT_MAX) <=> ($at[$b['encounter_id']]['seconds'] ?? PHP_INT_MAX));
        $rows = [...$rows, ...$rest];
        foreach ($wiped as $encounter => $wipe) {
            if (! isset($listed[$encounter])) {
                $rows[] = ['encounter_id' => $encounter, 'name' => $wipe['name'] ?? 'Encounter '.$encounter, 'kills' => 0, 'characters' => 0, 'median_ms' => null, 'median_at_s' => null];
            }
        }
        $rows = $wing === null ? $rows : $this->fought($rows, $wiped);
        $loot = $withLoot ? $this->loot(array_values(array_filter(array_column($rows, 'encounter_id')))) : [];

        return array_map(fn (array $row): array => [
            ...$row,
            'median_at_s' => $row['encounter_id'] === null ? null : ($at[$row['encounter_id']]['seconds'] ?? null),
            'median_progress' => $row['encounter_id'] === null ? null : ($at[$row['encounter_id']]['progress'] ?? null),
            'wipes' => $row['encounter_id'] === null ? 0 : ($wiped[$row['encounter_id']]['wipes'] ?? 0),
            'drop_kills' => $row['encounter_id'] === null ? 0 : ($every[$row['encounter_id']]['kills'] ?? 0),
            'drops' => $row['encounter_id'] === null ? [] : ($loot[$row['encounter_id']] ?? []),
        ], $rows);
    }

    /**
     * @param  int|list<int>|null  $rulesetId
     * @return array<int, array{encounter_id: int, name: string, kills: int, characters: int, median_ms: int|null}> by encounter id, most killed first
     */
    private function kills(int $instance, int|array|null $rulesetId, ?string $wing): array
    {
        $rows = $this->encounters('boss_kills', $instance, $rulesetId, $wing)
            ->whereNotNull('b.encounter_id')
            ->selectRaw("b.encounter_id, mode() within group (order by b.name) filter (where b.name <> '') as name, count(distinct floor(extract(epoch from b.at) / ?)) as kills, count(distinct b.character_id) as characters, percentile_cont(0.5) within group (order by b.duration_ms) filter (where b.duration_ms > 0) as median_ms", [BossDrops::GROUP_WINDOW_SECONDS])
            ->groupBy('b.encounter_id')
            ->havingRaw('count(distinct b.character_id) >= ?', [(int) config('scarlet.min_characters')])
            ->orderByRaw('count(distinct floor(extract(epoch from b.at) / ?)) desc', [BossDrops::GROUP_WINDOW_SECONDS])->orderBy('b.encounter_id')
            ->get();
        $answer = [];
        foreach ($rows as $row) {
            $answer[(int) $row->encounter_id] = [
                'encounter_id' => (int) $row->encounter_id,
                'name' => (string) ($row->name ?? 'Encounter '.$row->encounter_id),
                'kills' => (int) $row->kills,
                'characters' => (int) $row->characters,
                'median_ms' => $row->median_ms === null ? null : (int) round((float) $row->median_ms),
            ];
        }

        return $answer;
    }

    /**
     * The counted rows of a boss table (as `b`) in an instance and rulesets; with `$wing`, only those inside a merged run
     * of that wing (as `m`), found by the character and the time.
     *
     * @param  int|list<int>|null  $rulesetId
     */
    private function encounters(string $table, int $instance, int|array|null $rulesetId, ?string $wing): Builder
    {
        return DB::table($table.' as b')
            ->where('b.counted', true)->where('b.instance_id', $instance)
            ->when(is_int($rulesetId), fn (Builder $query): Builder => $query->where('b.ruleset_id', $rulesetId))
            ->when(is_array($rulesetId), fn (Builder $query): Builder => $query->whereIn('b.ruleset_id', $rulesetId))
            ->when($wing !== null, fn (Builder $query): Builder => $query->joinSub(
                MergedRuns::query($rulesetId, $instance, span: true, wing: $wing),
                'm',
                fn ($join) => $join->on('m.character_id', '=', 'b.character_id')->whereColumn('b.at', '>=', 'm.at')->whereColumn('b.at', '<=', 'm.end_at'),
            ));
    }

    /**
     * The middle seconds from a run's entry to its first kill of each encounter, and the middle share of the run gone by
     * then in thousandths, over the runs of the instance (and wing),
     * kept for an encounter where `scarlet.min_characters` characters killed it. The percentile has no query-builder
     * form, so `selectRaw` carries it.
     *
     * @param  int|list<int>|null  $rulesetId
     * @return array<int, array{seconds: int, progress: int|null}> by encounter id
     */
    private function offsets(int $instance, int|array|null $rulesetId, ?string $wing): array
    {
        $first = DB::query()->fromSub(MergedRuns::query($rulesetId, $instance, span: true, wing: $wing), 'm')
            ->join('boss_kills as b', fn ($join) => $join->on('b.character_id', '=', 'm.character_id')->whereColumn('b.at', '>=', 'm.at')->whereColumn('b.at', '<=', 'm.end_at'))
            ->where('b.counted', true)->where('b.instance_id', $instance)->whereNotNull('b.encounter_id')
            ->when(is_int($rulesetId), fn (Builder $query): Builder => $query->where('b.ruleset_id', $rulesetId))
            ->when(is_array($rulesetId), fn (Builder $query): Builder => $query->whereIn('b.ruleset_id', $rulesetId))
            ->groupBy('m.character_id', 'm.at', 'm.end_at', 'b.encounter_id')
            ->selectRaw('m.character_id, b.encounter_id, extract(epoch from min(b.at) - m.at) as seconds, extract(epoch from m.end_at - m.at) as span');
        $rows = DB::query()->fromSub($first, 'o')
            ->groupBy('encounter_id')
            ->havingRaw('count(distinct character_id) >= ?', [(int) config('scarlet.min_characters')])
            ->selectRaw('encounter_id, percentile_cont(0.5) within group (order by seconds) as seconds')
            ->selectRaw('percentile_cont(0.5) within group (order by least(1.0, seconds / span)::float8) filter (where span > 0) as progress')
            ->get();
        $answer = [];
        foreach ($rows as $row) {
            $answer[(int) $row->encounter_id] = [
                'seconds' => max(0, (int) round((float) $row->seconds)),
                'progress' => $row->progress === null ? null : max(0, min(1000, (int) round((float) $row->progress * 1000))),
            ];
        }

        return $answer;
    }

    /**
     * The bosses with a kill or a wipe, or all of them when none has one.
     *
     * @template T of array{encounter_id: int|null, kills: int}
     *
     * @param  list<T>  $rows
     * @param  array<int, array{wipes: int, name: string|null}>  $wiped
     * @return list<T>
     */
    private function fought(array $rows, array $wiped): array
    {
        $fought = array_values(array_filter($rows, fn (array $row): bool => $row['kills'] > 0 || ($row['encounter_id'] !== null && ($wiped[$row['encounter_id']]['wipes'] ?? 0) > 0)));

        return $fought === [] ? $rows : $fought;
    }

    /**
     * The lost fights of an instance by encounter: one wipe a {@see self::WIPE_WINDOW_SECONDS} however many players of
     * the group uploaded it.
     *
     * @param  int|list<int>|null  $rulesetId
     * @return array<int, array{wipes: int, name: string|null}> by encounter id
     */
    private function wipes(int $instance, int|array|null $rulesetId, ?string $wing): array
    {
        $rows = $this->encounters('boss_wipes', $instance, $rulesetId, $wing)
            ->selectRaw("b.encounter_id, mode() within group (order by b.name) filter (where b.name <> '') as name, count(distinct floor(extract(epoch from b.at) / ?)) as wipes", [self::WIPE_WINDOW_SECONDS])
            ->groupBy('b.encounter_id')
            ->havingRaw('count(distinct b.character_id) >= ?', [(int) config('scarlet.min_characters')])
            ->get();
        $answer = [];
        foreach ($rows as $row) {
            $answer[(int) $row->encounter_id] = ['wipes' => (int) $row->wipes, 'name' => $row->name === null ? null : (string) $row->name];
        }

        return $answer;
    }

    /**
     * @param  list<int>  $encounters
     * @return array<int, list<array{item_id: int, item: string, quality: int|null, dropped: int, drops: int, characters: int}>>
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
            'dropped' => $row['dropped'], 'drops' => $row['drops'], 'characters' => $row['characters'],
        ], $rows), $drops);
    }
}
