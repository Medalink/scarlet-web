<?php

namespace App\Actions\Fights;

use App\Support\Fights\CombatantNames;
use App\Support\Fights\FightLoader;
use App\Support\Fights\FightMatcher;
use App\Support\Fights\FightUpload;
use App\Support\Fights\FightWindows;
use App\Support\Fights\FightWriter;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

class ReconcileFights
{
    /** The advisory lock every reconcile takes first, so two uploaders of one fight never each make a fight of their own. */
    public const int LOCK = 4_019_201;

    private const int WINDOWS_PER_PASS = 100;

    private const int ROWS_PER_STATEMENT = 1000;

    public function __construct(
        private readonly FightLoader $loader,
        private readonly FightMatcher $matcher,
        private readonly FightWindows $windows,
        private readonly CombatantNames $names,
        private readonly FightWriter $writer,
    ) {}

    /**
     * Make the canonical fight tables (`fights`, `fight_sources`, `fight_combatants`, `combatants`) agree with the
     * counted `fight_*` rows of all uploaders for the fights these characters touch (docs/DESIGN.md, Combat log
     * fights): drop the sources whose upload is gone, no longer counted or just stored again (`$sessionStart`), then
     * build again, per instance key and only over the time span a change touched (plus the 30 s matching tolerance),
     * the fights that overlap that span and the counted uploads that have no fight, grouped by the identity rule
     * (`FightMatcher`). A fight keeps the lowest id among its old fights, and a re-decoded session's uploads take the id
     * of the old fight they overlap, so an address survives while its fight exists. A fight with no counted upload left
     * is deleted. Does nothing for characters with no fight rows. Safe to run twice.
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

            $prior = $sessionStart === null ? [] : $this->priorSources($characterIds, $sessionStart);
            [$lost, $sessions] = $this->dropStale($characterIds, $sessionStart);
            if ($sessionStart !== null) {
                foreach ($characterIds as $characterId) {
                    $sessions[] = [$characterId, $sessionStart];
                }
            }
            $unsourced = $this->loader->unsourced($characterIds);
            $guids = $this->names->refresh($sessions, $unsourced);

            $forgotten = [];
            if ($unsourced === []) {
                $orphans = $this->withoutSources($lost);
                $forgotten = $this->remove(array_map(fn (stdClass $fight): int => (int) $fight->id, $orphans));
                $lost = array_values(array_udiff($lost, $orphans, fn (stdClass $a, stdClass $b): int => $a->id <=> $b->id));
            }

            $keyless = array_values(array_filter($unsourced, fn (FightUpload $upload): bool => $upload->instanceKey === null));
            $keylessLost = array_values(array_map(fn (stdClass $fight): int => (int) $fight->id, array_filter($lost, fn (stdClass $fight): bool => $fight->instance_key === null)));
            [$gone, $seen] = $this->rebuild($keyless, $keylessLost, $prior);
            $forgotten = [...$forgotten, ...$gone];
            $guids = [...$guids, ...$seen];

            $windows = $this->windows->build(array_values(array_filter($unsourced, fn (FightUpload $upload): bool => $upload->instanceKey !== null)), $lost);
            foreach (array_chunk($windows, self::WINDOWS_PER_PASS) as $pass) {
                $existing = $this->loader->fightsIn($pass);
                $uploads = $this->loader->ofFights($existing);
                foreach ($pass as $window) {
                    $uploads = [...$uploads, ...$window->uploads];
                }
                [$gone, $seen] = $this->rebuild($uploads, $existing, $prior);
                $forgotten = [...$forgotten, ...$gone];
                $guids = [...$guids, ...$seen];
            }

            $this->names->apply($guids);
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
     * The sources of the session about to be stored again, which its new uploads take their old fight from.
     *
     * @param  list<int>  $characterIds
     * @return array<string, list<array{0: int, 1: int, 2: int}>> "character:session" => start, end and fight id of each source
     */
    private function priorSources(array $characterIds, int $sessionStart): array
    {
        $prior = [];
        $sources = DB::table('fight_sources')->whereIn('character_id', $characterIds)->where('session_start', $sessionStart)
            ->selectRaw('character_id, session_start, fight_id, (extract(epoch from started_at) * 1000)::bigint as start_ms, (extract(epoch from ended_at) * 1000)::bigint as end_ms')
            ->get();
        foreach ($sources as $source) {
            $prior[$source->character_id.':'.$source->session_start][] = [(int) $source->start_ms, (int) $source->end_ms, (int) $source->fight_id];
        }

        return $prior;
    }

    /**
     * Delete the sources of these characters whose upload is gone or not counted, and every source of the session
     * just stored.
     *
     * @param  list<int>  $characterIds
     * @return array{0: list<stdClass>, 1: list<array{0: int, 1: int}>} the fights that lost a source, and the sessions they lost it from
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

        $lost = DB::table('fights')->whereIn('id', $stale()->select('fight_id'))
            ->selectRaw('id, instance_key, (extract(epoch from first_start_at) * 1000)::bigint as first_ms, (extract(epoch from ended_at) * 1000)::bigint as ended_ms')
            ->get()->all();
        $sessions = array_map(
            fn (stdClass $row): array => [(int) $row->character_id, (int) $row->session_start],
            $stale()->select(['character_id', 'session_start'])->distinct()->get()->all(),
        );
        $stale()->delete();

        return [array_values($lost), array_values($sessions)];
    }

    /**
     * @param  list<stdClass>  $fights
     * @return list<stdClass> those with no source left
     */
    private function withoutSources(array $fights): array
    {
        $kept = [];
        foreach (array_chunk($fights, self::ROWS_PER_STATEMENT) as $chunk) {
            foreach (DB::table('fight_sources')->whereIn('fight_id', array_map(fn (stdClass $fight): int => (int) $fight->id, $chunk))->distinct()->pluck('fight_id') as $id) {
                $kept[(int) $id] = true;
            }
        }

        return array_values(array_filter($fights, fn (stdClass $fight): bool => ! isset($kept[(int) $fight->id])));
    }

    /**
     * Build the fights of some uploads again. The old fights lose their sources and combatants, the new ones take over
     * the lowest old id among their uploads (the uploads of a session just stored, their sources gone, take the id of
     * the old fight they overlap), and an old fight no new one took is deleted.
     *
     * @param  list<FightUpload>  $uploads
     * @param  list<int>  $existing  the fights that hold these uploads or lie where they do
     * @param  array<string, list<array{0: int, 1: int, 2: int}>>  $prior
     * @return array{0: list<int>, 1: list<string>} the combatants the old fights named, and the GUIDs of the new ones
     */
    private function rebuild(array $uploads, array $existing, array $prior): array
    {
        if ($uploads === [] && $existing === []) {
            return [[], []];
        }

        $owned = [];
        foreach (array_chunk($existing, self::ROWS_PER_STATEMENT) as $chunk) {
            foreach (DB::table('fight_sources')->whereIn('fight_id', $chunk)->get(['character_id', 'session_start', 'fight_no', 'fight_id']) as $source) {
                $owned[FightUpload::keyOf((int) $source->character_id, (int) $source->session_start, (int) $source->fight_no)] = (int) $source->fight_id;
            }
        }
        $present = array_flip($existing);
        $forgotten = $this->forget($existing);

        $plans = [];
        foreach ($this->matcher->components($uploads) as $component) {
            $ids = [];
            foreach ($component as $upload) {
                $id = $owned[$upload->key()] ?? $this->inherited($upload, $prior, $present);
                if ($id !== null) {
                    $ids[$id] = true;
                }
            }
            ksort($ids);
            $plans[] = [$component, array_keys($ids)];
        }
        usort($plans, fn (array $a, array $b): int => ($a[1][0] ?? PHP_INT_MAX) <=> ($b[1][0] ?? PHP_INT_MAX));

        $claimed = [];
        $fights = [];
        foreach ($plans as [$component, $ids]) {
            $id = null;
            foreach ($ids as $candidate) {
                if (! isset($claimed[$candidate])) {
                    $id = $candidate;
                    $claimed[$candidate] = true;
                    break;
                }
            }
            $fights[] = [$component, $id];
        }
        [$written, $guids] = $this->writer->write($fights);

        $this->remove(array_values(array_diff($existing, $written)));

        return [$forgotten, $guids];
    }

    /**
     * The old fight a re-decoded upload belongs to: the one of its session that overlaps it and began nearest to it.
     *
     * @param  array<string, list<array{0: int, 1: int, 2: int}>>  $prior
     * @param  array<int, int>  $present  fight ids that still exist, as keys
     */
    private function inherited(FightUpload $upload, array $prior, array $present): ?int
    {
        $best = null;
        foreach ($prior["{$upload->characterId}:{$upload->sessionStart}"] ?? [] as [$start, $end, $fightId]) {
            if (! isset($present[$fightId]) || $start > $upload->endMs() || $upload->startMs > $end) {
                continue;
            }
            $candidate = [abs($start - $upload->startMs), $fightId];
            if ($best === null || $candidate < $best) {
                $best = $candidate;
            }
        }

        return $best[1] ?? null;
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
        foreach (array_chunk($fightIds, self::ROWS_PER_STATEMENT) as $chunk) {
            foreach (DB::table('fight_combatants')->whereIn('fight_id', $chunk)->distinct()->pluck('combatant_id') as $id) {
                $combatants[(int) $id] = (int) $id;
            }
            DB::table('fight_combatants')->whereIn('fight_id', $chunk)->delete();
            DB::table('fight_sources')->whereIn('fight_id', $chunk)->delete();
        }

        return array_values($combatants);
    }

    /**
     * Delete these fights with their sources and combatants.
     *
     * @param  list<int>  $fightIds
     * @return list<int> the combatants they named
     */
    private function remove(array $fightIds): array
    {
        $combatants = $this->forget($fightIds);
        foreach (array_chunk($fightIds, self::ROWS_PER_STATEMENT) as $chunk) {
            DB::table('fights')->whereIn('id', $chunk)->delete();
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
        foreach (array_chunk(array_values(array_unique($combatantIds)), self::ROWS_PER_STATEMENT) as $chunk) {
            DB::table('combatants')->whereIn('id', $chunk)
                ->whereNotExists(fn (Builder $named) => $named->selectRaw('1')->from('fight_combatants')->whereColumn('fight_combatants.combatant_id', 'combatants.id'))
                ->delete();
        }
    }
}
