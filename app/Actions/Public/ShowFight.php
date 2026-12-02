<?php

namespace App\Actions\Public;

use App\Support\Fights\FightDetails;
use App\Support\Fights\FightListing;
use App\Support\Fights\FightTotals;
use App\Support\HiddenPlayers;
use App\Support\NameKind;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use stdClass;

class ShowFight
{
    public function __construct(private readonly FightTotals $totals, private readonly FightDetails $details, private readonly FightListing $listing, private readonly ResolveNames $names, private readonly HiddenPlayers $hidden) {}

    /**
     * What `/fights/{id}` shows (docs/DESIGN.md, Combat log fights, Fight and player pages): the fight, its players with
     * their figures and what each did, and the creatures fought, from the upload the fight's own figures come from. Null
     * for an id no fight has.
     *
     * @return array{fight: array<string, mixed>, players: list<array<string, mixed>>, creatures: list<array{npc: int, seen: int, died: int, damage: int}>, names: array{spell: array<int, string>, npc: array<int, string>}}|null
     */
    public function handle(int $id): ?array
    {
        $fight = DB::table('fights')->where('id', $id)->first();
        if ($fight === null) {
            return null;
        }
        $rows = DB::table('fight_combatants as fc')->join('combatants as c', 'c.id', '=', 'fc.combatant_id')->where('fc.fight_id', $id)
            ->get(['c.id', 'c.guid', 'c.name', 'c.class_file', 'fc.character_id', 'fc.session_start', 'fc.fight_no', 'fc.p', 'fc.at'])->all();
        $rows = array_values($rows);
        $figures = $this->totals->of([$id])[$id] ?? [];
        $details = $this->details->of($rows);
        $creatures = $this->creatures($fight);

        $players = [];
        foreach ($rows as $row) {
            $players[] = [
                'id' => (int) $row->id,
                'name' => $this->hidden->shown((string) $row->name, (string) $row->guid),
                'class' => $row->class_file,
                'figures' => $figures[(int) $row->id] ?? FightTotals::ZERO,
                ...$details['players'][(int) $row->id],
            ];
        }
        usort($players, fn (array $a, array $b): int => [$b['figures']['damage'], $a['name']] <=> [$a['figures']['damage'], $b['name']]);

        return [
            'fight' => [
                'id' => (int) $fight->id,
                'kind' => (string) $fight->kind,
                'name' => $fight->name,
                'success' => $fight->success === null ? null : (bool) $fight->success,
                'seconds' => $fight->seconds === null ? null : (float) $fight->seconds,
                'instance' => $this->listing->instance($fight->instance_key),
                'at' => Carbon::parse($fight->first_start_at)->utc(),
                'uploads' => (int) $fight->uploads,
                'difficulty' => $fight->difficulty_id === null ? null : (int) $fight->difficulty_id,
                'group_size' => $fight->group_size === null ? null : (int) $fight->group_size,
            ],
            'players' => $players,
            'creatures' => $creatures,
            'names' => [
                'spell' => $this->names->handle(NameKind::Spell, $details['spells']),
                'npc' => $this->names->handle(NameKind::Npc, [...$details['npcs'], ...array_column($creatures, 'npc')]),
            ],
        ];
    }

    /** @return list<array{npc: int, seen: int, died: int, damage: int}> */
    private function creatures(stdClass $fight): array
    {
        $start = DB::table('fight_sources')->where('character_id', $fight->source_character_id)->where('session_start', $fight->source_session_start)->where('fight_no', $fight->source_fight_no)->value('started_at');
        if ($start === null) {
            return [];
        }

        $rows = DB::table('fight_creatures')
            ->where(['character_id' => $fight->source_character_id, 'session_start' => $fight->source_session_start, 'fight_no' => $fight->source_fight_no, 'at' => $start, 'counted' => true])
            ->orderByDesc('damage')->orderBy('npc_id')->get(['npc_id', 'seen', 'died', 'damage'])
            ->map(fn (object $row): array => ['npc' => (int) $row->npc_id, 'seen' => (int) $row->seen, 'died' => (int) $row->died, 'damage' => (int) $row->damage])->all();

        return array_values($rows);
    }
}
