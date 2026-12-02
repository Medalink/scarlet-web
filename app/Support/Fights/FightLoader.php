<?php

namespace App\Support\Fights;

use App\Support\FactTable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

/** Reads counted uploads of fights, with their players, from the `fight_*` fact tables. */
final class FightLoader
{
    private const array COLUMNS = ['character_id', 'session_start', 'fight_no', 'kind', 'encounter_ids', 'difficulty_id', 'group_size', 'success', 'seconds', 'instance_key', 'events', 'name'];

    /**
     * The counted uploads of these characters that no fight has as a source yet.
     *
     * @param  list<int>  $characterIds
     * @return Collection<int, stdClass>
     */
    public function unsourced(array $characterIds): Collection
    {
        return $this->unsourcedQuery($characterIds)->get(['fight_uploads.instance_key']);
    }

    /**
     * Every counted upload with one of these instance keys, whoever sent it.
     *
     * @param  list<string>  $keys
     */
    public function forKeys(array $keys): FightBatch
    {
        return $this->hydrate($this->uploads()->whereIn('fight_uploads.instance_key', $keys)->get());
    }

    /**
     * The counted uploads of these characters that have no instance key and no fight yet.
     *
     * @param  list<int>  $characterIds
     */
    public function singles(array $characterIds): FightBatch
    {
        return $this->hydrate($this->uploads($this->unsourcedQuery($characterIds)->whereNull('fight_uploads.instance_key'))->get());
    }

    /** @param  list<int>  $characterIds */
    private function unsourcedQuery(array $characterIds): Builder
    {
        return DB::table('fight_uploads')
            ->where('fight_uploads.counted', true)
            ->whereIn('fight_uploads.character_id', $characterIds)
            ->whereNotExists(fn (Builder $source) => $source->selectRaw('1')->from('fight_sources')
                ->whereColumn('fight_sources.character_id', 'fight_uploads.character_id')
                ->whereColumn('fight_sources.session_start', 'fight_uploads.session_start')
                ->whereColumn('fight_sources.fight_no', 'fight_uploads.fight_no'));
    }

    private function uploads(?Builder $query = null): Builder
    {
        return ($query ?? DB::table('fight_uploads')->where('fight_uploads.counted', true))
            ->select(array_map(fn (string $column): string => "fight_uploads.{$column}", self::COLUMNS))
            ->selectRaw('(extract(epoch from fight_uploads.at) * 1000)::bigint as start_ms');
    }

    /** @param  Collection<int, stdClass>  $rows */
    private function hydrate(Collection $rows): FightBatch
    {
        if ($rows->isEmpty()) {
            return new FightBatch([], []);
        }
        $wanted = [];
        foreach ($rows as $row) {
            $wanted[FightUpload::keyOf((int) $row->character_id, (int) $row->session_start, (int) $row->fight_no)] = true;
        }
        $players = $this->players($rows, $wanted);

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
                guids: array_fill_keys(array_keys($players[$key] ?? []), true),
            );
        }

        return new FightBatch($uploads, $players);
    }

    /**
     * @param  Collection<int, stdClass>  $rows
     * @param  array<string, true>  $wanted  upload keys
     * @return array<string, array<string, FightPlayer>>
     */
    private function players(Collection $rows, array $wanted): array
    {
        $characters = $rows->pluck('character_id')->unique()->values()->all();
        $sessions = $rows->pluck('session_start')->unique()->values()->all();
        $first = (int) $rows->min('start_ms');
        $last = (int) $rows->max('start_ms');

        $weights = [];
        $spells = DB::table('fight_spells')
            ->whereIn('character_id', $characters)->whereIn('session_start', $sessions)
            ->whereBetween('at', [$this->instant($first), $this->instant($last)])
            ->groupBy('character_id', 'session_start', 'fight_no', 'p')
            ->selectRaw('character_id, session_start, fight_no, p, sum(count)::bigint as weight')
            ->get();
        foreach ($spells as $spell) {
            $weights[FightUpload::keyOf((int) $spell->character_id, (int) $spell->session_start, (int) $spell->fight_no)][(int) $spell->p] = (int) $spell->weight;
        }

        $players = [];
        $found = DB::table('fight_players')
            ->whereIn('character_id', $characters)->whereIn('session_start', $sessions)
            ->whereBetween('at', [$this->instant($first), $this->instant($last)])
            ->get(['character_id', 'session_start', 'fight_no', 'p', 'guid', 'name', 'class_file']);
        foreach ($found as $player) {
            $key = FightUpload::keyOf((int) $player->character_id, (int) $player->session_start, (int) $player->fight_no);
            if (! isset($wanted[$key]) || isset($players[$key][$player->guid])) {
                continue;
            }
            $players[$key][$player->guid] = new FightPlayer(
                p: (int) $player->p,
                guid: $player->guid,
                name: $player->name,
                classFile: $player->class_file,
                weight: $weights[$key][(int) $player->p] ?? 0,
            );
        }

        return $players;
    }

    private function instant(int $milliseconds): string
    {
        return FactTable::instant($milliseconds);
    }
}
