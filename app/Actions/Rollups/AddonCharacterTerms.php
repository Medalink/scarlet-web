<?php

namespace App\Actions\Rollups;

use App\Support\AddonKind;
use App\Support\AddonOrigin;
use App\Support\ClaimStatus;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class AddonCharacterTerms
{
    private const string SCOPE_CHARACTER = 'c';

    /**
     * What other addons counted of one character's kills, quests, dungeon runs and boss kills (docs/DESIGN.md, Addon
     * counts, Reading), one query for each: the counted `kills` of the `rxp` kill claims that count or count in part,
     * one for each `rxp` quest claim that counts, the counted `runs` of the `fdj` run claims that count or count in
     * part, and the counted `bosses` of the `nf` boss claims that count or count in part. A claim is read only while
     * no addon day of the character lacks a reconcile version. A quest claim adds a turn-in, never its XP: the page
     * shows no quest XP total. Read on each request, like the Scarlet terms beside them, so a reconcile that moves a
     * kill from a claim to a Scarlet row never shows it on both sides.
     *
     * @return array{kills: int, quests: int, runs: int, bosses: int}
     */
    public function handle(int $characterId): array
    {
        return [
            'kills' => $this->total($this->claims($characterId, AddonKind::Kill, AddonOrigin::RxpGuides, ClaimStatus::adding())
                ->selectRaw('coalesce(sum((counted ->> ?)::bigint), 0) as total', ['kills'])),
            'quests' => $this->total($this->claims($characterId, AddonKind::Xp, AddonOrigin::RxpGuides, [ClaimStatus::Counted->value])
                ->selectRaw('count(*) as total')),
            'runs' => $this->total($this->claims($characterId, AddonKind::Run, AddonOrigin::ForeverDungeonJournal, ClaimStatus::adding())
                ->selectRaw('coalesce(sum((counted ->> ?)::bigint), 0) as total', ['runs'])),
            'bosses' => $this->total($this->claims($characterId, AddonKind::Boss, AddonOrigin::NaowhForever, ClaimStatus::adding())
                ->selectRaw('coalesce(sum((counted ->> ?)::bigint), 0) as total', ['bosses'])),
        ];
    }

    private function total(Builder $query): int
    {
        return (int) $query->value('total');
    }

    /** @param  list<string>  $statuses */
    private function claims(int $characterId, AddonKind $kind, AddonOrigin $origin, array $statuses): Builder
    {
        return DB::table('addon_claims')
            ->where('character_id', $characterId)
            ->where('kind', $kind->value)
            ->where('origin', $origin->value)
            ->where('scope', self::SCOPE_CHARACTER)
            ->whereIn('status', $statuses)
            ->whereNotExists(fn (Builder $days): Builder => $days->selectRaw('1')->from('addon_days')
                ->whereColumn('addon_days.character_id', 'addon_claims.character_id')->whereNull('addon_days.reconcile_version'));
    }
}
