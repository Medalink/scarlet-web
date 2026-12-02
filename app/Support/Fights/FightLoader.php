<?php

namespace App\Support\Fights;

use App\Support\FactTable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Reads counted uploads of fights, with their players, from the `fight_*` fact tables. Every read is bound by
 * characters and by the time the rows lie in, so a read touches the chunks of the fights asked for and no others.
 */
final class FightLoader
{
    private const array COLUMNS = ['character_id', 'session_start', 'fight_no', 'kind', 'encounter_ids', 'difficulty_id', 'group_size', 'success', 'seconds', 'instance_key', 'events', 'name'];

    private const int ROWS_PER_READ = 1000;

    private const int WINDOWS_PER_READ = 150;

    /**
     * The counted uploads of these characters that no fight has as a source yet.
     *
     * @param  list<int>  $characterIds
     * @return list<FightUpload>
     */
    public function unsourced(array $characterIds): array
    {
        $rows = DB::table('fight_uploads')
            ->where('fight_uploads.counted', true)
            ->whereIn('fight_uploads.character_id', $characterIds)
            ->whereNotExists(fn (Builder $source) => $source->selectRaw('1')->from('fight_sources')
                ->whereColumn('fight_sources.character_id', 'fight_uploads.character_id')
                ->whereColumn('fight_sources.session_start', 'fight_uploads.session_start')
                ->whereColumn('fight_sources.fight_no', 'fight_uploads.fight_no'));

        return $this->hydrate($this->select($rows)->get());
    }

    /**
     * The counted uploads that are the sources of these fights.
     *
     * @param  list<int>  $fightIds
     * @return list<FightUpload>
     */
    public function ofFights(array $fightIds): array
    {
        $uploads = [];
        foreach (array_chunk($fightIds, self::ROWS_PER_READ) as $chunk) {
            $sources = DB::table('fight_sources')->whereIn('fight_id', $chunk)
                ->selectRaw('character_id, session_start, fight_no, (extract(epoch from started_at) * 1000)::bigint as start_ms')
                ->get();
            if ($sources->isEmpty()) {
                continue;
            }
            $wanted = [];
            foreach ($sources as $source) {
                $wanted[FightUpload::keyOf((int) $source->character_id, (int) $source->session_start, (int) $source->fight_no)] = true;
            }
            $rows = $this->select(DB::table('fight_uploads')->where('fight_uploads.counted', true)
                ->whereIn('fight_uploads.character_id', $sources->pluck('character_id')->unique()->values()->all())
                ->whereIn('fight_uploads.session_start', $sources->pluck('session_start')->unique()->values()->all())
                ->whereBetween('fight_uploads.at', [FactTable::instant((int) $sources->min('start_ms')), FactTable::instant((int) $sources->max('start_ms'))]))
                ->get()
                ->filter(fn (stdClass $row): bool => isset($wanted[FightUpload::keyOf((int) $row->character_id, (int) $row->session_start, (int) $row->fight_no)]));
            $uploads = [...$uploads, ...$this->hydrate($rows)];
        }

        return $uploads;
    }

    /**
     * The fights that hold an instance key of these windows and overlap its padded span.
     *
     * @param  list<FightWindow>  $windows
     * @return list<int>
     */
    public function fightsIn(array $windows): array
    {
        $ids = [];
        foreach (array_chunk($windows, self::WINDOWS_PER_READ) as $chunk) {
            $found = DB::table('fights')->where(function (Builder $query) use ($chunk): void {
                foreach ($chunk as $window) {
                    $query->orWhere(fn (Builder $one) => $one->where('instance_key', $window->instanceKey)
                        ->where('ended_at', '>=', FactTable::instant($window->fromMs - FightMatcher::WINDOW_MS))
                        ->where('first_start_at', '<=', FactTable::instant($window->untilMs + FightMatcher::WINDOW_MS)));
                }
            })->pluck('id');
            foreach ($found as $id) {
                $ids[(int) $id] = (int) $id;
            }
        }

        return array_values($ids);
    }

    private function select(Builder $query): Builder
    {
        return $query
            ->select(array_map(fn (string $column): string => "fight_uploads.{$column}", self::COLUMNS))
            ->selectRaw('(extract(epoch from fight_uploads.at) * 1000)::bigint as start_ms');
    }

    /**
     * @param  Collection<int, stdClass>  $rows
     * @return list<FightUpload>
     */
    private function hydrate(Collection $rows): array
    {
        if ($rows->isEmpty()) {
            return [];
        }
        $wanted = [];
        foreach ($rows as $row) {
            $wanted[FightUpload::keyOf((int) $row->character_id, (int) $row->session_start, (int) $row->fight_no)] = true;
        }
        $players = $this->players($rows, $wanted);
        $stored = $this->stored($rows);

        $uploads = [];
        foreach ($rows as $row) {
            $key = FightUpload::keyOf((int) $row->character_id, (int) $row->session_start, (int) $row->fight_no);
            $uploads[] = new FightUpload(
                characterId: (int) $row->character_id,
                sessionStart: (int) $row->session_start,
                fightNo: (int) $row->fight_no,
                startMs: (int) $row->start_ms,
                durationMs: (int) round(((float) $row->seconds) * 1000),
                kind: (string) $row->kind,
                encounterIds: $row->encounter_ids,
                instanceKey: $row->instance_key,
                events: (int) $row->events,
                difficultyId: $row->difficulty_id === null ? null : (int) $row->difficulty_id,
                groupSize: $row->group_size === null ? null : (int) $row->group_size,
                success: $row->success === null ? null : (bool) $row->success,
                name: $row->name,
                seconds: $row->seconds,
                guids: $players[$key] ?? [],
                stored: $stored[$row->character_id.':'.$row->session_start] ?? PHP_INT_MAX,
            );
        }

        return $uploads;
    }

    /**
     * @param  Collection<int, stdClass>  $rows
     * @param  array<string, true>  $wanted  upload keys
     * @return array<string, array<string, int>> upload key => guid => the player's number in that upload
     */
    private function players(Collection $rows, array $wanted): array
    {
        $found = DB::table('fight_players')
            ->whereIn('character_id', $rows->pluck('character_id')->unique()->values()->all())
            ->whereIn('session_start', $rows->pluck('session_start')->unique()->values()->all())
            ->whereBetween('at', [FactTable::instant((int) $rows->min('start_ms')), FactTable::instant((int) $rows->max('start_ms'))])
            ->get(['character_id', 'session_start', 'fight_no', 'p', 'guid']);

        $players = [];
        foreach ($found as $player) {
            $key = FightUpload::keyOf((int) $player->character_id, (int) $player->session_start, (int) $player->fight_no);
            if (isset($wanted[$key])) {
                $players[$key][$player->guid] ??= (int) $player->p;
            }
        }

        return $players;
    }

    /**
     * @param  Collection<int, stdClass>  $rows
     * @return array<string, int> "character:session" => session row id
     */
    private function stored(Collection $rows): array
    {
        $ids = [];
        $sessions = DB::table('sessions')
            ->whereIn('character_id', $rows->pluck('character_id')->unique()->values()->all())
            ->whereIn('session_start', $rows->pluck('session_start')->unique()->values()->all())
            ->get(['id', 'character_id', 'session_start']);
        foreach ($sessions as $session) {
            $ids[$session->character_id.':'.$session->session_start] = (int) $session->id;
        }

        return $ids;
    }
}
