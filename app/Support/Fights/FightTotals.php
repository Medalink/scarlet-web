<?php

namespace App\Support\Fights;

use App\Support\HiddenPlayers;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

/**
 * The figures of the players of canonical fights (docs/DESIGN.md, Combat log fights, Fight and player pages). Each
 * player's rows are read from the one upload their `fight_combatants` row names, so a fight seen by several uploaders
 * is never added up twice.
 */
final class FightTotals
{
    public const array ZERO = ['damage' => 0, 'healing' => 0, 'taken' => 0, 'deaths' => 0, 'interrupts' => 0, 'dispels' => 0];

    /**
     * @param  list<int>  $fightIds
     * @param  int|null  $combatantId  keeps the figures of one player
     * @return array<int, array<int, array{damage: int, healing: int, taken: int, deaths: int, interrupts: int, dispels: int}>> fight id => combatant id => figures
     */
    public function of(array $fightIds, ?int $combatantId = null): array
    {
        if ($fightIds === []) {
            return [];
        }
        $figures = [];
        $spells = $this->rows('fight_spells', $fightIds, $combatantId)
            ->whereIn('r.kind', [SpellKind::Damage->value, SpellKind::Healing->value, SpellKind::Absorb->value, SpellKind::Taken->value])
            ->selectRaw('coalesce(sum(r.amount) filter (where r.kind = ?), 0) as damage, coalesce(sum(r.amount) filter (where r.kind in (?, ?)), 0) as healing, coalesce(sum(r.amount) filter (where r.kind = ?), 0) as taken', [SpellKind::Damage->value, SpellKind::Healing->value, SpellKind::Absorb->value, SpellKind::Taken->value]);
        foreach ($spells->get() as $row) {
            $figures[(int) $row->fight_id][(int) $row->combatant_id] = [...self::ZERO, 'damage' => (int) $row->damage, 'healing' => (int) $row->healing, 'taken' => (int) $row->taken];
        }
        $actions = $this->rows('fight_actions', $fightIds, $combatantId)
            ->whereIn('r.kind', [ActionKind::Interrupt->value, ActionKind::Dispel->value])
            ->selectRaw('coalesce(sum(r.count) filter (where r.kind = ?), 0) as interrupts, coalesce(sum(r.count) filter (where r.kind = ?), 0) as dispels', [ActionKind::Interrupt->value, ActionKind::Dispel->value]);
        foreach ($actions->get() as $row) {
            $figures[(int) $row->fight_id][(int) $row->combatant_id] = [...($figures[(int) $row->fight_id][(int) $row->combatant_id] ?? self::ZERO), 'interrupts' => (int) $row->interrupts, 'dispels' => (int) $row->dispels];
        }
        $deaths = $this->rows('fight_deaths', $fightIds, $combatantId)->selectRaw('count(*) as deaths');
        foreach ($deaths->get() as $row) {
            $figures[(int) $row->fight_id][(int) $row->combatant_id] = [...($figures[(int) $row->fight_id][(int) $row->combatant_id] ?? self::ZERO), 'deaths' => (int) $row->deaths];
        }

        return $figures;
    }

    /**
     * The player with the most damage in each fight.
     *
     * @param  list<int>  $fightIds
     * @return array<int, array{name: string, damage: int}> fight id => the player
     */
    public function top(array $fightIds): array
    {
        $best = [];
        foreach ($this->of($fightIds) as $fight => $players) {
            foreach ($players as $combatant => $figures) {
                if ($figures['damage'] > ($best[$fight]['damage'] ?? 0)) {
                    $best[$fight] = ['combatant' => $combatant, 'damage' => $figures['damage']];
                }
            }
        }
        $combatants = DB::table('combatants')->whereIn('id', array_column($best, 'combatant'))->get(['id', 'name', 'guid'])->keyBy('id');
        $hidden = app(HiddenPlayers::class);

        return array_map(fn (array $one): array => ['name' => $hidden->shown((string) ($combatants[$one['combatant']]->name ?? ''), (string) ($combatants[$one['combatant']]->guid ?? '')), 'damage' => $one['damage']], $best);
    }

    /** @param list<int> $fightIds */
    private function rows(string $table, array $fightIds, ?int $combatantId): Builder
    {
        return DB::table('fight_combatants as fc')
            ->join($table.' as r', fn (JoinClause $join) => $join
                ->on('r.character_id', '=', 'fc.character_id')->on('r.session_start', '=', 'fc.session_start')
                ->on('r.fight_no', '=', 'fc.fight_no')->on('r.p', '=', 'fc.p')->on('r.at', '=', 'fc.at'))
            ->whereIn('fc.fight_id', $fightIds)
            ->where('r.counted', true)
            ->when($combatantId !== null, fn (Builder $query) => $query->where('fc.combatant_id', $combatantId))
            ->groupBy('fc.fight_id', 'fc.combatant_id')
            ->select('fc.fight_id', 'fc.combatant_id');
    }
}
