<?php

namespace App\Actions\Fights;

use App\Support\FactTable;
use App\Support\Fights\FightBatch;
use App\Support\Fights\FightFigures;
use App\Support\Fights\FightLoader;
use App\Support\Fights\FightMatcher;
use App\Support\Fights\FightUpload;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class ReconcileFights
{
    /** The advisory lock every reconcile takes first, so two uploaders of one fight never each make a fight of their own. */
    public const int LOCK = 4_019_201;

    private const int KEYS_PER_PASS = 100;

    private const int ROWS_PER_INSERT = 1000;

    public function __construct(
        private readonly FightLoader $loader,
        private readonly FightMatcher $matcher,
        private readonly FightFigures $figures,
    ) {}

    /**
     * Make the canonical fight tables (`fights`, `fight_sources`, `fight_combatants`, `combatants`) agree with the
     * counted `fight_*` rows of all uploaders for the fights these characters touch (docs/DESIGN.md, Combat log
     * fights): drop the sources whose upload is gone, no longer counted or just stored again (`$sessionStart`), then
     * build again every fight that shares an instance key with one of them, and every counted upload that has no
     * fight, grouped by the identity rule (`FightMatcher`). A fight keeps the lowest id among its old fights, one
     * with no counted upload left is deleted. Does nothing for characters with no fight rows. Safe to run twice.
     *
     * @param  list<int>  $characterIds
     * @param  int|null  $sessionStart  the session just stored, whose fight numbers mean other fights now
     */
    public function handle(array $characterIds, ?int $sessionStart = null): void
    {
        if ($characterIds === [] || ! $this->involved($characterIds)) {
            return;
        }

        DB::transaction(function () use ($characterIds, $sessionStart): void {
            DB::select('select pg_advisory_xact_lock(?)', [self::LOCK]);

            $touched = $this->dropStale($characterIds, $sessionStart);
            $fights = DB::table('fights')->whereIn('id', $touched)->get(['id', 'instance_key']);
            $keyless = array_values($fights->whereNull('instance_key')->pluck('id')->map(fn ($id): int => (int) $id)->all());
            $keys = array_values(array_unique(array_filter(
                [...$fights->pluck('instance_key')->all(), ...$this->loader->unsourced($characterIds)->pluck('instance_key')->all()],
                fn (?string $key): bool => $key !== null,
            )));

            $forgotten = $this->forget($keyless);
            DB::table('fights')->whereIn('id', $keyless)->delete();
            foreach (array_chunk($keys, self::KEYS_PER_PASS) as $chunk) {
                $existing = array_values(DB::table('fights')->whereIn('instance_key', $chunk)->pluck('id')->map(fn ($id): int => (int) $id)->all());
                $forgotten = [...$forgotten, ...$this->rebuild($this->loader->forKeys($chunk), $existing)];
            }
            $forgotten = [...$forgotten, ...$this->rebuild($this->loader->singles($characterIds), [])];

            $this->dropUnnamed($forgotten);
        });
    }

    /** @param  list<int>  $characterIds */
    private function involved(array $characterIds): bool
    {
        return DB::table('fight_sources')->whereIn('character_id', $characterIds)->exists()
            || DB::table('fight_uploads')->whereIn('character_id', $characterIds)->exists();
    }

    /**
     * Delete the sources of these characters whose upload is gone or not counted, and every source of the session
     * just stored.
     *
     * @param  list<int>  $characterIds
     * @return list<int> the fights that lost a source
     */
    private function dropStale(array $characterIds, ?int $sessionStart): array
    {
        $stale = fn (): Builder => DB::table('fight_sources')
            ->whereIn('character_id', $characterIds)
            ->where(function (Builder $query) use ($sessionStart): void {
                if ($sessionStart !== null) {
                    $query->where('session_start', $sessionStart);
                }
                $query->orWhereNotExists(fn (Builder $upload) => $upload->selectRaw('1')->from('fight_uploads')
                    ->whereColumn('fight_uploads.character_id', 'fight_sources.character_id')
                    ->whereColumn('fight_uploads.session_start', 'fight_sources.session_start')
                    ->whereColumn('fight_uploads.fight_no', 'fight_sources.fight_no')
                    ->where('fight_uploads.counted', true));
            });

        $fightIds = array_values($stale()->distinct()->pluck('fight_id')->map(fn ($id): int => (int) $id)->all());
        $stale()->delete();

        return $fightIds;
    }

    /**
     * Build the fights of a batch of uploads again. The old fights lose their sources and combatants, the new ones
     * take over the lowest old id among their uploads, and an old fight no new one took is deleted.
     *
     * @param  list<int>  $existing  the fights that already hold one of the batch's instance keys
     * @return list<int> combatants the old fights named
     */
    private function rebuild(FightBatch $batch, array $existing): array
    {
        if ($batch->uploads === [] && $existing === []) {
            return [];
        }

        $owned = [];
        foreach (array_chunk($existing, self::ROWS_PER_INSERT) as $chunk) {
            foreach (DB::table('fight_sources')->whereIn('fight_id', $chunk)->get(['character_id', 'session_start', 'fight_no', 'fight_id']) as $source) {
                $owned[FightUpload::keyOf((int) $source->character_id, (int) $source->session_start, (int) $source->fight_no)] = (int) $source->fight_id;
            }
        }
        $forgotten = $this->forget($existing);

        $claimed = [];
        $sources = [];
        $members = [];
        $seen = [];
        $plans = [];
        foreach ($this->matcher->components($batch->uploads) as $component) {
            $ids = [];
            foreach ($component as $upload) {
                if (isset($owned[$upload->key()])) {
                    $ids[$owned[$upload->key()]] = true;
                }
            }
            ksort($ids);
            $plans[] = [$component, array_keys($ids)];
        }
        usort($plans, fn (array $a, array $b): int => ($a[1][0] ?? PHP_INT_MAX) <=> ($b[1][0] ?? PHP_INT_MAX));

        foreach ($plans as [$component, $ids]) {
            $id = null;
            foreach ($ids as $candidate) {
                if (! isset($claimed[$candidate])) {
                    $id = $candidate;
                    break;
                }
            }
            $own = $this->figures->own($component);
            $fightId = $this->writeFight($id, $own, $component);
            $claimed[$fightId] = true;

            foreach ($component as $upload) {
                $sources[] = [
                    'character_id' => $upload->characterId,
                    'session_start' => $upload->sessionStart,
                    'fight_no' => $upload->fightNo,
                    'fight_id' => $fightId,
                    'started_at' => FactTable::instant($upload->startMs),
                    'ended_at' => FactTable::instant($upload->endMs()),
                    'events' => $upload->events,
                ];
            }
            $firstMs = min(array_map(fn (FightUpload $upload): int => $upload->startMs, $component));
            $lastMs = max(array_map(fn (FightUpload $upload): int => $upload->startMs, $component));
            foreach ($this->figures->players($component, $own, $batch->players) as $guid => [$upload, $player, $classFile]) {
                $members[] = [$fightId, $guid, $upload, $player->p];
                $known = $seen[$guid] ?? null;
                $seen[$guid] = [
                    'name' => $known === null || $lastMs >= $known['last'] ? $player->name : $known['name'],
                    'class_file' => $classFile ?? ($known['class_file'] ?? null),
                    'first' => min($firstMs, $known['first'] ?? $firstMs),
                    'last' => max($lastMs, $known['last'] ?? $lastMs),
                ];
            }
        }

        foreach (array_chunk($sources, self::ROWS_PER_INSERT) as $chunk) {
            DB::table('fight_sources')->insert($chunk);
        }
        $ids = $this->combatants($seen);
        $rows = array_map(fn (array $member): array => [
            'fight_id' => $member[0],
            'combatant_id' => $ids[$member[1]],
            'character_id' => $member[2]->characterId,
            'session_start' => $member[2]->sessionStart,
            'fight_no' => $member[2]->fightNo,
            'p' => $member[3],
            'at' => FactTable::instant($member[2]->startMs),
        ], $members);
        foreach (array_chunk($rows, self::ROWS_PER_INSERT) as $chunk) {
            DB::table('fight_combatants')->insert($chunk);
        }

        DB::table('fights')->whereIn('id', array_values(array_diff($existing, array_keys($claimed))))->delete();

        return $forgotten;
    }

    /**
     * Insert the fight, or write its row over `$id`, with the figures of the upload that counted the most events.
     *
     * @param  non-empty-list<FightUpload>  $component
     */
    private function writeFight(?int $id, FightUpload $own, array $component): int
    {
        $row = [
            'kind' => $own->kind,
            'instance_key' => $own->instanceKey,
            'encounter_ids' => $own->encounterIds,
            'difficulty_id' => $own->difficultyId,
            'group_size' => $own->groupSize,
            'success' => $own->success,
            'name' => $own->name,
            'seconds' => $own->seconds,
            'events' => $own->events,
            'first_start_at' => FactTable::instant(min(array_map(fn (FightUpload $upload): int => $upload->startMs, $component))),
            'last_start_at' => FactTable::instant(max(array_map(fn (FightUpload $upload): int => $upload->startMs, $component))),
            'ended_at' => FactTable::instant(max(array_map(fn (FightUpload $upload): int => $upload->endMs(), $component))),
            'uploads' => count($component),
            'source_character_id' => $own->characterId,
            'source_session_start' => $own->sessionStart,
            'source_fight_no' => $own->fightNo,
        ];
        if ($id === null) {
            return (int) DB::table('fights')->insertGetId($row);
        }
        DB::table('fights')->where('id', $id)->update($row);

        return $id;
    }

    /**
     * Write the players' rows, widening the time each was seen and taking the name and class of the latest fight.
     *
     * @param  array<string, array{name: string|null, class_file: string|null, first: int, last: int}>  $seen
     * @return array<string, int> guid => combatant id
     */
    private function combatants(array $seen): array
    {
        $ids = [];
        foreach (array_chunk(array_keys($seen), self::ROWS_PER_INSERT) as $guids) {
            $known = DB::table('combatants')->whereIn('guid', $guids)
                ->selectRaw('id, guid, name, class_file, (extract(epoch from first_seen_at) * 1000)::bigint as first_ms, (extract(epoch from last_seen_at) * 1000)::bigint as last_ms')
                ->get()->keyBy('guid');
            $new = [];
            foreach ($guids as $guid) {
                $now = $seen[$guid];
                $was = $known->get($guid);
                if ($was === null) {
                    $new[] = ['guid' => $guid, 'name' => $now['name'], 'class_file' => $now['class_file'], 'first_seen_at' => FactTable::instant($now['first']), 'last_seen_at' => FactTable::instant($now['last'])];

                    continue;
                }
                $ids[$guid] = (int) $was->id;
                $latest = $now['last'] >= (int) $was->last_ms;
                $change = [
                    'name' => $latest && $now['name'] !== null ? $now['name'] : $was->name,
                    'class_file' => $latest && $now['class_file'] !== null ? $now['class_file'] : ($was->class_file ?? $now['class_file']),
                    'first_seen_at' => FactTable::instant(min($now['first'], (int) $was->first_ms)),
                    'last_seen_at' => FactTable::instant(max($now['last'], (int) $was->last_ms)),
                ];
                if ($change['name'] !== $was->name || $change['class_file'] !== $was->class_file || $now['first'] < (int) $was->first_ms || $now['last'] > (int) $was->last_ms) {
                    DB::table('combatants')->where('id', $was->id)->update($change);
                }
            }
            foreach (array_chunk($new, self::ROWS_PER_INSERT) as $rows) {
                DB::table('combatants')->insertOrIgnore($rows);
            }
            foreach (DB::table('combatants')->whereIn('guid', $guids)->pluck('id', 'guid') as $guid => $id) {
                $ids[(string) $guid] = (int) $id;
            }
        }

        return $ids;
    }

    /**
     * Delete the sources and combatants of these fights, leaving the fights.
     *
     * @param  list<int>  $fightIds
     * @return list<int> the combatants they named
     */
    private function forget(array $fightIds): array
    {
        $combatants = [];
        foreach (array_chunk($fightIds, self::ROWS_PER_INSERT) as $chunk) {
            $named = array_values(DB::table('fight_combatants')->whereIn('fight_id', $chunk)->pluck('combatant_id')->map(fn ($id): int => (int) $id)->all());
            $combatants = [...$combatants, ...$named];
            DB::table('fight_combatants')->whereIn('fight_id', $chunk)->delete();
            DB::table('fight_sources')->whereIn('fight_id', $chunk)->delete();
        }

        return $combatants;
    }

    /**
     * Delete the combatants no fight names.
     *
     * @param  list<int>  $combatantIds
     */
    private function dropUnnamed(array $combatantIds): void
    {
        foreach (array_chunk(array_values(array_unique($combatantIds)), self::ROWS_PER_INSERT) as $chunk) {
            DB::table('combatants')->whereIn('id', $chunk)
                ->whereNotExists(fn (Builder $named) => $named->selectRaw('1')->from('fight_combatants')->whereColumn('fight_combatants.combatant_id', 'combatants.id'))
                ->delete();
        }
    }
}
