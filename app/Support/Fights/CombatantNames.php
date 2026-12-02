<?php

namespace App\Support\Fights;

use App\Support\FactTable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The name and class of a combatant are elected from what the uploaders gave (docs/DESIGN.md, Combat log fights, Names),
 * not taken from the latest line, so one uploader cannot rename a GUID. `combatant_votes` holds what each counted
 * session called each GUID, which is read in place of the compressed `fight_players` chunks.
 */
final class CombatantNames
{
    private const int GUIDS_PER_READ = 1000;

    private const int SESSIONS_PER_WRITE = 100;

    /**
     * Write the votes of some sessions again: the sessions of these uploads from their `fight_players` rows, and no
     * votes for the sessions that only lost rows.
     *
     * @param  list<array{0: int, 1: int}>  $lost  character id and session start of sessions whose fights lost their sources
     * @param  list<FightUpload>  $uploads  counted uploads with no fight yet
     * @return list<string> the GUIDs whose votes were removed
     */
    public function refresh(array $lost, array $uploads): array
    {
        $sessions = [];
        foreach ($lost as [$characterId, $sessionStart]) {
            $sessions["{$characterId}:{$sessionStart}"] = [$characterId, $sessionStart];
        }
        $spans = [];
        foreach ($uploads as $upload) {
            $key = "{$upload->characterId}:{$upload->sessionStart}";
            $sessions[$key] = [$upload->characterId, $upload->sessionStart];
            $known = $spans[$key] ?? [$upload->startMs, $upload->startMs];
            $spans[$key] = [min($known[0], $upload->startMs), max($known[1], $upload->startMs)];
        }

        $removed = [];
        foreach (array_chunk($sessions, self::SESSIONS_PER_WRITE, true) as $chunk) {
            $of = function (Builder $query) use ($chunk): void {
                foreach ($chunk as [$characterId, $sessionStart]) {
                    $query->orWhere(fn (Builder $one) => $one->where('character_id', $characterId)->where('session_start', $sessionStart));
                }
            };
            foreach (DB::table('combatant_votes')->where($of)->distinct()->pluck('guid') as $guid) {
                $removed[(string) $guid] = true;
            }
            DB::table('combatant_votes')->where($of)->delete();

            foreach ($chunk as $key => [$characterId, $sessionStart]) {
                if (! isset($spans[$key])) {
                    continue;
                }
                [$from, $until] = $spans[$key];
                DB::table('combatant_votes')->insertUsing(
                    ['character_id', 'session_start', 'guid', 'name', 'class_file', 'logger'],
                    DB::table('fight_players')->distinct()
                        ->where('character_id', $characterId)->where('session_start', $sessionStart)->where('counted', true)
                        ->whereBetween('at', [FactTable::instant($from), FactTable::instant($until)])
                        ->select(['character_id', 'session_start', 'guid', 'name', 'class_file', 'logger']),
                );
            }
        }

        return array_keys($removed);
    }

    /**
     * Give the combatants of these GUIDs the name and class their votes elect. A GUID with no vote keeps what it has.
     *
     * @param  list<string>  $guids
     */
    public function apply(array $guids): void
    {
        foreach (array_chunk(array_values(array_unique($guids)), self::GUIDS_PER_READ) as $chunk) {
            $names = $this->elect($chunk, 'name');
            $classes = $this->elect($chunk, 'class_file');
            foreach (DB::table('combatants')->whereIn('guid', $chunk)->get(['id', 'guid', 'name', 'class_file']) as $combatant) {
                $change = [
                    'name' => $names[$combatant->guid] ?? $combatant->name,
                    'class_file' => $classes[$combatant->guid] ?? $combatant->class_file,
                ];
                if ($change['name'] !== $combatant->name || $change['class_file'] !== $combatant->class_file) {
                    DB::table('combatants')->where('id', $combatant->id)->update($change);
                }
            }
        }
    }

    /**
     * Per GUID, the value of `$column` its uploaders elect: the one the player's own log gave, else the one most
     * uploaders gave, ties to the earliest stored session.
     *
     * @param  list<string>  $guids
     * @return array<string, string>
     */
    private function elect(array $guids, string $column): array
    {
        $rows = DB::table('combatant_votes as v')
            ->join('characters as c', 'c.id', '=', 'v.character_id')
            ->join('sessions as s', fn ($join) => $join->on('s.character_id', '=', 'v.character_id')->on('s.session_start', '=', 'v.session_start'))
            ->whereIn('v.guid', $guids)
            ->whereNotNull("v.{$column}")
            ->groupBy('v.guid', "v.{$column}")
            ->select(['v.guid', "v.{$column} as value"])
            ->selectRaw('count(distinct v.character_id) as uploaders, min(s.id) as stored, max(v.session_start) as latest, bool_or(v.logger and c.guid = v.guid) as own')
            ->get();

        $options = [];
        foreach ($rows as $row) {
            $own = (bool) $row->own;
            $options[$row->guid][] = [[$own ? 0 : 1, $own ? -(int) $row->latest : 0, -(int) $row->uploaders, (int) $row->stored, (string) $row->value], (string) $row->value];
        }

        $elected = [];
        foreach ($options as $guid => $list) {
            usort($list, fn (array $a, array $b): int => $a[0] <=> $b[0]);
            $elected[(string) $guid] = $list[0][1];
        }

        return $elected;
    }
}
