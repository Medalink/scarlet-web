<?php

namespace App\Actions\Public;

use App\Models\Character;
use App\Support\DeathCause;
use App\Support\RollupRead;
use Illuminate\Support\Facades\DB;

class HardcoreFallen
{
    /** Cards the memorial shows. */
    public const int SHOWN = 12;

    public function __construct(private readonly RollupRead $read, private readonly ListRulesets $rulesets, private readonly ResolvePlayerName $players) {}

    /**
     * The newest public hardcore characters of the uploaders that have died, by the time of their first counted hardcore
     * death (docs/DESIGN.md, Hardcore memorial). A private character is never listed, and the read is not cached, so a
     * character made private leaves the list at once. `level` is the death's, else the character's own.
     *
     * @return list<array{name: string, class: string|null, race: string|null, level: int|null, zone: string|null, killer: string|null, at: string}>
     */
    public function handle(int $limit = self::SHOWN): array
    {
        $ids = array_values(array_map(fn (array $ruleset): int => $ruleset['id'], array_filter($this->rulesets->handle(), fn (array $ruleset): bool => $ruleset['hardcore'])));
        if ($ids === []) {
            return [];
        }

        $first = $this->read->table('deaths', $ids)
            ->where('counted', true)
            ->whereIn('character_id', Character::query()->where('is_public', true)->select('id'))
            ->selectRaw('distinct on (character_id) character_id, at, level, zone_id, killer_kind, killer, environmental_type')
            ->orderBy('character_id')->orderBy('at')->orderBy('session_start');

        $rows = DB::query()->fromSub($first, 'd')
            ->join('characters as c', 'c.id', '=', 'd.character_id')
            ->leftJoin('zones as z', 'z.id', '=', 'd.zone_id')
            ->orderByDesc('d.at')->orderBy('c.name')
            ->limit($limit)
            ->get(['c.name', 'c.class', 'c.race', 'c.level as character_level', 'd.level', 'z.name as zone', 'd.killer', 'd.environmental_type', 'd.at', 'd.character_id']);

        return array_values($rows->map(fn (object $row): array => [
            'name' => (string) $row->name,
            'class' => $row->class,
            'race' => $row->race,
            'level' => $row->level !== null ? (int) $row->level : ($row->character_level !== null ? (int) $row->character_level : null),
            'zone' => $row->zone,
            'killer' => DeathCause::name($row->killer, $row->environmental_type, $this->players->handle([(string) $row->killer], (int) $row->character_id)),
            'at' => (string) $row->at,
        ])->all());
    }
}
