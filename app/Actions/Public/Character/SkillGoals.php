<?php

namespace App\Actions\Public\Character;

use App\Support\NameKind;
use App\Support\SkillHoldings;
use App\Support\SkillKind;
use App\Support\SkillListingKind;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use stdClass;

class SkillGoals
{
    public const string PROFESSION = 'profession';

    public const string WEAPON = 'weapon';

    /** The skills the Scarlet app lists under Professions; every other skill is a weapon or defense skill. */
    public const array PROFESSIONS = [
        'Alchemy', 'Blacksmithing', 'Enchanting', 'Engineering', 'Herbalism', 'Jewelcrafting', 'Leatherworking', 'Mining', 'Skinning',
        'Tailoring', 'Inscription', 'Cooking', 'Fishing', 'First Aid', 'Archaeology', 'Riding', 'Lockpicking',
    ];

    private const string LANGUAGE_PREFIX = 'Language:';

    /**
     * The skills of the app's Character Overview: each skill the character's lines name, with a ceiling above 1 and no
     * language, its name, last rank and ceiling, and whether it is a profession or a weapon and defense skill, by name.
     * `unlearned` is null while the skill is learned. When a session's baseline no longer listed it, it holds the rank and
     * ceiling it had, when it was last held and when the first baseline without it was read (`SkillHoldings`).
     * `names` are the names the character's lines called it.
     *
     * @return list<array{name: string, names: list<string>, rank: int, max: int, kind: string, unlearned: array{last_held: string, gone_by: string}|null}>
     */
    public function handle(int $characterId): array
    {
        $lines = DB::table('skill_ups')->where('character_id', $characterId)->where('counted', true)->where('kind', SkillKind::Line->value)->whereNotNull('skill_id')
            ->orderBy('session_start')->orderBy('at')->orderBy('skill_id')
            ->selectRaw('session_start, skill_id, skill_rank, max_rank, baseline, (extract(epoch from at) * 1000)::bigint as ms')->get();
        if ($lines->isEmpty()) {
            return [];
        }
        $listings = DB::table('skill_listings')->where('character_id', $characterId)->where('counted', true)->orderBy('session_start')->orderBy('at')
            ->get(['session_start', 'kind', 'skill_id', 'name', 'category_id', 'collapsed', 'category_ids']);
        $voted = DB::table('names')->where('kind', NameKind::Skill->value)->whereIn('id', $lines->pluck('skill_id')->unique()->values()->all())
            ->orderBy('id')->orderByDesc('votes')->orderBy('name')->get(['id', 'name'])->unique('id')->pluck('name', 'id')->map(fn (mixed $name): string => (string) $name)->all();
        $own = [];
        foreach ($listings as $row) {
            if ($row->kind === SkillListingKind::Name->value && $row->skill_id !== null && (string) $row->name !== '') {
                $own[(int) $row->skill_id] = (string) $row->name;
            }
        }
        $global = array_replace($voted, $own);

        $perLines = $lines->groupBy('session_start');
        $perListings = $listings->groupBy('session_start');
        $holdings = new SkillHoldings($global);
        foreach ($perLines->keys()->merge($perListings->keys())->unique()->sort()->values() as $session) {
            $holdings->session(
                array_values($perListings->get($session, collect())->map(fn (stdClass $row): array => self::listing($row))->all()),
                array_values($perLines->get($session, collect())->map(fn (stdClass $row): array => self::line($row))->all()),
            );
        }

        $skills = [];
        foreach ($holdings->skills() as $skill) {
            if ($skill['max'] <= 1 || str_starts_with($skill['name'], self::LANGUAGE_PREFIX)) {
                continue;
            }
            $skills[] = [
                'name' => $skill['name'], 'names' => $skill['names'], 'rank' => $skill['rank'], 'max' => $skill['max'],
                'kind' => in_array($skill['name'], self::PROFESSIONS, true) ? self::PROFESSION : self::WEAPON,
                'unlearned' => $skill['gone_at'] === null ? null : ['last_held' => self::instant($skill['last_at']), 'gone_by' => self::instant($skill['gone_at'])],
            ];
        }

        return $skills;
    }

    /** @return array{kind: string, skill_id: int|null, name: string|null, category_id: int|null, collapsed: bool|null, category_ids: string|null} */
    private static function listing(stdClass $row): array
    {
        return [
            'kind' => (string) $row->kind, 'skill_id' => $row->skill_id === null ? null : (int) $row->skill_id, 'name' => $row->name === null ? null : (string) $row->name,
            'category_id' => $row->category_id === null ? null : (int) $row->category_id, 'collapsed' => $row->collapsed === null ? null : (bool) $row->collapsed,
            'category_ids' => $row->category_ids === null ? null : (string) $row->category_ids,
        ];
    }

    /** @return array{skill_id: int, rank: int, max: int, at: int, baseline: bool} */
    private static function line(stdClass $row): array
    {
        return ['skill_id' => (int) $row->skill_id, 'rank' => (int) $row->skill_rank, 'max' => (int) $row->max_rank, 'at' => (int) $row->ms, 'baseline' => (bool) $row->baseline];
    }

    private static function instant(int $ms): string
    {
        return CarbonImmutable::createFromTimestampMsUTC($ms)->toIso8601ZuluString();
    }
}
