<?php

namespace App\Support\Fights;

use App\Support\HiddenPlayers;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * What each player of one canonical fight did, from the rows of the upload their `fight_combatants` row names: damage and
 * healing by spell, the deaths with their last hits and the auras with the longest uptime. `p<n>` in a hit is the player
 * of that same upload, so it is read through that upload's `fight_players`, never through `fight_combatants.p`.
 */
final class FightDetails
{
    public const int SPELLS = 12;

    public const int AURAS = 20;

    /**
     * @param  list<stdClass>  $players  the `id`, `character_id`, `session_start`, `fight_no`, `p` and `at` of each combatant row
     * @return array{players: array<int, array{damage: list<array{spell: int, amount: int, count: int}>, healing: list<array{spell: int, amount: int, count: int}>, deaths: list<array{seconds: float|null, hits: list<array{spell: int|string|null, amount: int, overkill: int, npc: int|null, player: string|null}>}>, auras: list<array{spell: int, buff: bool, seconds: float|null, applies: int}>}>, spells: list<int>, npcs: list<int>}
     */
    public function of(array $players): array
    {
        /** @var array<int, array{damage: list<array{spell: int, amount: int, count: int}>, healing: list<array{spell: int, amount: int, count: int}>, deaths: list<array{seconds: float|null, hits: list<array{spell: int|string|null, amount: int, overkill: int, npc: int|null, player: string|null}>}>, auras: list<array{spell: int, buff: bool, seconds: float|null, applies: int}>}> $out */
        $out = [];
        $uploads = [];
        foreach ($players as $player) {
            $uploads[$player->character_id.'|'.$player->session_start.'|'.$player->fight_no.'|'.$player->at][] = $player;
            $out[(int) $player->id] = ['damage' => [], 'healing' => [], 'deaths' => [], 'auras' => []];
        }
        $spells = [];
        $npcs = [];
        foreach ($uploads as $members) {
            $upload = $members[0];
            $byP = [];
            foreach ($members as $member) {
                $byP[(int) $member->p] = (int) $member->id;
            }
            $where = ['character_id' => $upload->character_id, 'session_start' => $upload->session_start, 'fight_no' => $upload->fight_no, 'at' => $upload->at, 'counted' => true];
            foreach ($this->spells($where, array_keys($byP)) as $p => $lists) {
                $out[$byP[$p]] = [...$out[$byP[$p]], 'damage' => $lists['damage'], 'healing' => $lists['healing']];
            }
            $named = [];
            foreach (DB::table('fight_players')->where($where)->get(['p', 'name', 'guid']) as $one) {
                $named[(int) $one->p] = $one->name === null ? null : app(HiddenPlayers::class)->shown((string) $one->name, (string) $one->guid);
            }
            foreach ($this->deaths($where, array_keys($byP), $named) as $p => $deaths) {
                $out[$byP[$p]] = [...$out[$byP[$p]], 'deaths' => $deaths];
            }
            foreach ($this->auras($where, array_keys($byP)) as $p => $auras) {
                $out[$byP[$p]] = [...$out[$byP[$p]], 'auras' => $auras];
            }
        }
        foreach ($out as $one) {
            foreach ([...$one['damage'], ...$one['healing'], ...$one['auras']] as $row) {
                $spells[] = $row['spell'];
            }
            foreach ($one['deaths'] as $death) {
                foreach ($death['hits'] as $hit) {
                    if (is_int($hit['spell'])) {
                        $spells[] = $hit['spell'];
                    }
                    if ($hit['npc'] !== null) {
                        $npcs[] = $hit['npc'];
                    }
                }
            }
        }

        return ['players' => $out, 'spells' => array_values(array_unique($spells)), 'npcs' => array_values(array_unique($npcs))];
    }

    /**
     * @param  array<string, mixed>  $where
     * @param  list<int>  $ps
     * @return array<int, array{damage: list<array{spell: int, amount: int, count: int}>, healing: list<array{spell: int, amount: int, count: int}>}>
     */
    private function spells(array $where, array $ps): array
    {
        $rows = DB::table('fight_spells')->where($where)->whereIn('p', $ps)
            ->whereIn('kind', [SpellKind::Damage->value, SpellKind::Healing->value, SpellKind::Absorb->value])
            ->groupBy('p', 'spell_id')
            ->selectRaw('p, spell_id, coalesce(sum(amount) filter (where kind = ?), 0) as damage, coalesce(sum(count) filter (where kind = ?), 0) as hits, coalesce(sum(amount) filter (where kind in (?, ?)), 0) as healing, coalesce(sum(count) filter (where kind in (?, ?)), 0) as heals', [SpellKind::Damage->value, SpellKind::Damage->value, SpellKind::Healing->value, SpellKind::Absorb->value, SpellKind::Healing->value, SpellKind::Absorb->value])
            ->get();
        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row->p]['damage'][] = ['spell' => (int) $row->spell_id, 'amount' => (int) $row->damage, 'count' => (int) $row->hits];
            $out[(int) $row->p]['healing'][] = ['spell' => (int) $row->spell_id, 'amount' => (int) $row->healing, 'count' => (int) $row->heals];
        }
        foreach ($out as $p => $lists) {
            foreach (['damage', 'healing'] as $list) {
                $kept = array_values(array_filter($lists[$list], fn (array $row): bool => $row['amount'] > 0));
                usort($kept, fn (array $a, array $b): int => [$b['amount'], $a['spell']] <=> [$a['amount'], $b['spell']]);
                $out[$p][$list] = array_slice($kept, 0, self::SPELLS);
            }
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $where
     * @param  list<int>  $ps
     * @param  array<int|string, string|null>  $named  the names of the upload's players by `p`
     * @return array<int, list<array{seconds: float|null, hits: list<array{spell: int|string|null, amount: int, overkill: int, npc: int|null, player: string|null}>}>>
     */
    private function deaths(array $where, array $ps, array $named): array
    {
        $out = [];
        foreach (DB::table('fight_deaths')->where($where)->whereIn('p', $ps)->orderBy('seconds')->get(['p', 'seconds', 'hits']) as $row) {
            $hits = [];
            foreach (is_array($list = json_decode((string) $row->hits, true)) ? $list : [] as $hit) {
                $hits[] = $this->hit(is_array($hit) ? $hit : [], $named);
            }
            $out[(int) $row->p][] = ['seconds' => $row->seconds === null ? null : (float) $row->seconds, 'hits' => $hits];
        }

        return $out;
    }

    /**
     * @param  array<mixed>  $hit
     * @param  array<int|string, string|null>  $named
     * @return array{spell: int|string|null, amount: int, overkill: int, npc: int|null, player: string|null}
     */
    private function hit(array $hit, array $named): array
    {
        $spell = $hit['spell'] ?? null;
        $by = $hit['by'] ?? null;
        $player = is_string($by) && preg_match('/^p(\d+)$/', $by, $found) === 1 ? ($named[(int) $found[1]] ?? null) : null;

        return [
            'spell' => is_int($spell) || (is_string($spell) && ctype_digit($spell)) ? (int) $spell : (is_string($spell) ? $spell : null),
            'amount' => (int) ($hit['amount'] ?? 0),
            'overkill' => (int) ($hit['overkill'] ?? 0),
            'npc' => is_int($by) || (is_string($by) && ctype_digit($by)) ? (int) $by : null,
            'player' => $player,
        ];
    }

    /**
     * @param  array<string, mixed>  $where
     * @param  list<int>  $ps
     * @return array<int, list<array{spell: int, buff: bool, seconds: float|null, applies: int}>>
     */
    private function auras(array $where, array $ps): array
    {
        $out = [];
        foreach (DB::table('fight_auras')->where($where)->whereIn('p', $ps)->orderByDesc('seconds')->orderBy('spell_id')->get(['p', 'type', 'spell_id', 'seconds', 'applies']) as $row) {
            if (count($out[(int) $row->p] ?? []) < self::AURAS) {
                $out[(int) $row->p][] = ['spell' => (int) $row->spell_id, 'buff' => $row->type === AuraType::Buff->value, 'seconds' => $row->seconds === null ? null : (float) $row->seconds, 'applies' => (int) $row->applies];
            }
        }

        return $out;
    }
}
