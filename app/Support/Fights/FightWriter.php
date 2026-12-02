<?php

namespace App\Support\Fights;

use App\Support\FactTable;
use Illuminate\Support\Facades\DB;

/**
 * Writes the canonical rows of fights that are already grouped and ranked: the `fights` row, its `fight_sources`, and
 * the `fight_combatants` of its players with the `combatants` they name (docs/DESIGN.md, Combat log fights).
 */
final class FightWriter
{
    private const int ROWS_PER_INSERT = 1000;

    public function __construct(private readonly FightFigures $figures) {}

    /**
     * @param  list<array{0: non-empty-list<FightUpload>, 1: int|null}>  $fights  the uploads of each fight, and the id it keeps
     * @return array{0: list<int>, 1: list<string>} the ids written, and the GUIDs of the players
     */
    public function write(array $fights): array
    {
        $ids = [];
        $sources = [];
        $members = [];
        $seen = [];
        foreach ($fights as [$component, $id]) {
            $ranked = $this->figures->ranked($component);
            $fightId = $this->fight($id, $ranked[0], $component);
            $ids[] = $fightId;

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
            foreach ($this->figures->players($ranked) as $guid => $upload) {
                $members[] = [$fightId, $guid, $upload, $upload->guids[$guid]];
                $known = $seen[$guid] ?? null;
                $seen[$guid] = ['first' => min($firstMs, $known['first'] ?? $firstMs), 'last' => max($lastMs, $known['last'] ?? $lastMs)];
            }
        }

        foreach (array_chunk($sources, self::ROWS_PER_INSERT) as $chunk) {
            DB::table('fight_sources')->insert($chunk);
        }
        $combatants = $this->combatants($seen);
        $rows = array_map(fn (array $member): array => [
            'fight_id' => $member[0],
            'combatant_id' => $combatants[$member[1]],
            'character_id' => $member[2]->characterId,
            'session_start' => $member[2]->sessionStart,
            'fight_no' => $member[2]->fightNo,
            'p' => $member[3],
            'at' => FactTable::instant($member[2]->startMs),
        ], $members);
        foreach (array_chunk($rows, self::ROWS_PER_INSERT) as $chunk) {
            DB::table('fight_combatants')->insert($chunk);
        }

        return [$ids, array_keys($seen)];
    }

    /**
     * Insert the fight, or write its row over `$id`, with the figures of the upload most uploads agree with.
     *
     * @param  non-empty-list<FightUpload>  $component
     */
    private function fight(?int $id, FightUpload $own, array $component): int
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
     * Make a combatant of each GUID, widening the time it was seen. Names and classes come from the election.
     *
     * @param  array<string, array{first: int, last: int}>  $seen
     * @return array<string, int> guid => combatant id
     */
    private function combatants(array $seen): array
    {
        $ids = [];
        foreach (array_chunk(array_keys($seen), self::ROWS_PER_INSERT) as $guids) {
            $known = DB::table('combatants')->whereIn('guid', $guids)
                ->selectRaw('id, guid, (extract(epoch from first_seen_at) * 1000)::bigint as first_ms, (extract(epoch from last_seen_at) * 1000)::bigint as last_ms')
                ->get()->keyBy('guid');
            $new = [];
            foreach ($guids as $guid) {
                $now = $seen[$guid];
                $was = $known->get($guid);
                if ($was === null) {
                    $new[] = ['guid' => $guid, 'first_seen_at' => FactTable::instant($now['first']), 'last_seen_at' => FactTable::instant($now['last'])];

                    continue;
                }
                if ($now['first'] < (int) $was->first_ms || $now['last'] > (int) $was->last_ms) {
                    DB::table('combatants')->where('id', $was->id)->update([
                        'first_seen_at' => FactTable::instant(min($now['first'], (int) $was->first_ms)),
                        'last_seen_at' => FactTable::instant(max($now['last'], (int) $was->last_ms)),
                    ]);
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
}
