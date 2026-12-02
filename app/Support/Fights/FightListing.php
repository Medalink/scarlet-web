<?php

namespace App\Support\Fights;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** The fights a page lists (an encounter's, a run's): the row of each, how many players it holds and its top damage player. */
final class FightListing
{
    public function __construct(private readonly FightTotals $totals) {}

    /**
     * @param  Builder  $fights  a query over `fights as f`, in the order to list
     * @return list<array{id: int, kind: string, name: string|null, success: bool|null, seconds: float|null, instance: int|null, at: Carbon, players: int, top: array{name: string, damage: int}|null}>
     */
    public function rows(Builder $fights, int $limit): array
    {
        $rows = $fights->limit($limit)->get(['f.id', 'f.kind', 'f.name', 'f.success', 'f.seconds', 'f.instance_key', 'f.first_start_at']);
        $ids = array_values($rows->map(fn (object $row): int => (int) $row->id)->all());
        $players = DB::table('fight_combatants')->whereIn('fight_id', $ids)->groupBy('fight_id')->selectRaw('fight_id, count(*) as players')->pluck('players', 'fight_id');
        $top = $this->totals->top($ids);

        return array_values($rows->map(fn (object $row): array => [
            'id' => (int) $row->id,
            'kind' => (string) $row->kind,
            'name' => $row->name,
            'success' => $row->success === null ? null : (bool) $row->success,
            'seconds' => $row->seconds === null ? null : (float) $row->seconds,
            'instance' => $this->instance($row->instance_key),
            'at' => Carbon::parse($row->first_start_at)->utc(),
            'players' => (int) ($players[$row->id] ?? 0),
            'top' => $top[(int) $row->id] ?? null,
        ])->all());
    }

    /** The instance id of an instance key (`server-instanceID-zoneUID`), null for an open-world key or none. */
    public function instance(?string $key): ?int
    {
        $id = (int) (explode('-', (string) $key)[1] ?? 0);

        return $id > 0 ? $id : null;
    }
}
