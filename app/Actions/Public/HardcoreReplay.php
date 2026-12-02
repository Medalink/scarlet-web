<?php

namespace App\Actions\Public;

use App\Actions\Public\ClassPage\BuildClassPage;
use App\Models\Character;
use App\Support\ClassPage\ClassPage;
use App\Support\DeathCause;
use App\Support\NameKind;
use App\Support\RollupRead;
use Illuminate\Support\Facades\DB;

class HardcoreReplay
{
    /** Hits the recap lists: the last ones before the death. */
    public const int HITS = 20;

    public function __construct(
        private readonly RollupRead $read,
        private readonly ListRulesets $rulesets,
        private readonly BuildClassPage $class,
        private readonly ResolvePlayerName $players,
    ) {}

    /**
     * The replay of a public hardcore character's first counted hardcore death (docs/DESIGN.md, Hardcore memorial); null
     * when the character is unknown, private or has not died, so the page cannot tell them apart. `hits` run from the
     * oldest to the killing blow, `position` is where the character stood when the map has it, and `sessions` sums the
     * counted hardcore sessions up to the one it died in.
     *
     * @return array{character: Character, level: int|null, at: string, zone: string|null, killer: string|null, position: array{u: float, v: float}|null, hits: list<array{amount: int|null, spell: string|null, source: string, hp: int|null, max_hp: int|null, killing: bool}>, sessions: array{played_ms: int, first_level: int|null, top_level: int|null, kills: int, quests: int, dungeon_runs: int}, class: ClassPage|null}|null
     */
    public function handle(string $name): ?array
    {
        $character = Character::query()->where('name_key', Character::keyFor($name))->where('is_public', true)->first();
        $ids = array_values(array_map(fn (array $ruleset): int => $ruleset['id'], array_filter($this->rulesets->handle(), fn (array $ruleset): bool => $ruleset['hardcore'])));
        if ($character === null || $ids === []) {
            return null;
        }
        $death = $this->read->table('deaths', $ids)
            ->where('character_id', $character->id)->where('counted', true)
            ->orderBy('at')->orderBy('session_start')
            ->selectRaw('at, session_start, level, u, v, killer, environmental_type, (select z.name from zones z where z.id = deaths.zone_id) as zone')
            ->first();
        if ($death === null) {
            return null;
        }
        $sessions = $this->read->table('sessions', $ids)
            ->where('character_id', $character->id)->where('counted', true)->where('session_start', '<=', $death->session_start)
            ->selectRaw('coalesce(sum(played_ms), 0) as played_ms, min(level_start) as first_level, max(level_end) as top_level, coalesce(sum(kills), 0) as kills, coalesce(sum(quests_done), 0) as quests, coalesce(sum(dungeon_runs), 0) as dungeon_runs')
            ->first();

        return [
            'character' => $character,
            'level' => $death->level !== null ? (int) $death->level : ($sessions?->top_level !== null ? (int) $sessions->top_level : null),
            'at' => (string) $death->at,
            'zone' => $death->zone,
            'killer' => DeathCause::name($death->killer, $death->environmental_type, $this->players->handle([(string) $death->killer], $character->id)),
            'position' => $death->u === null || $death->v === null ? null : ['u' => round((float) $death->u, 5), 'v' => round((float) $death->v, 5)],
            'hits' => $this->hits($character->id, (int) $death->session_start, (string) $death->at),
            'sessions' => [
                'played_ms' => (int) ($sessions->played_ms ?? 0),
                'first_level' => $sessions?->first_level === null ? null : (int) $sessions->first_level,
                'top_level' => $sessions?->top_level === null ? null : (int) $sessions->top_level,
                'kills' => (int) ($sessions->kills ?? 0),
                'quests' => (int) ($sessions->quests ?? 0),
                'dungeon_runs' => (int) ($sessions->dungeon_runs ?? 0),
            ],
            'class' => $this->class->handle($character),
        ];
    }

    /** @return list<array{amount: int|null, spell: string|null, source: string, hp: int|null, max_hp: int|null, killing: bool}> */
    private function hits(int $characterId, int $sessionStart, string $at): array
    {
        $rows = DB::table('death_hits')->where('character_id', $characterId)->where('session_start', $sessionStart)->where('at', $at)
            ->where('counted', true)->where('pos', '<=', self::HITS)->orderByDesc('pos')
            ->get(['pos', 'spell_id', 'amount', 'source', 'environmental', 'environmental_type', 'hp', 'max_hp']);
        $spells = [];
        $wanted = array_values(array_unique(array_filter($rows->pluck('spell_id')->all(), fn (mixed $id): bool => $id !== null && (int) $id > 0)));
        if ($wanted !== []) {
            foreach (DB::table('names')->where('kind', NameKind::Spell->value)->whereIn('id', $wanted)->orderBy('votes')->get(['id', 'name']) as $row) {
                $spells[(int) $row->id] = (string) $row->name;
            }
        }

        $names = $this->players->handle(array_map(fn (object $row): string => (string) $row->source, $rows->all()), $characterId);

        return array_values($rows->map(fn (object $row): array => [
            'amount' => $row->amount === null ? null : (int) $row->amount,
            'spell' => $row->spell_id === null ? null : ($spells[(int) $row->spell_id] ?? null),
            'source' => DeathCause::name($row->source, $row->environmental ? ($row->environmental_type ?? DeathCause::WORLD) : null, $names) ?? DeathCause::WORLD,
            'hp' => $row->hp === null ? null : (int) $row->hp,
            'max_hp' => $row->max_hp === null ? null : (int) $row->max_hp,
            'killing' => (int) $row->pos === 1,
        ])->all());
    }
}
