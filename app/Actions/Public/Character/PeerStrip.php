<?php

namespace App\Actions\Public\Character;

use App\Actions\Rollups\RebuildCharacterRates as Rates;
use App\Models\Character;
use App\Support\PeerFigure;
use App\Support\Recap\Peers;
use App\View\Sc\Compare;
use Illuminate\Support\Facades\DB;

/**
 * A character's pace, deaths and work against the plausible characters of its class and ruleset that played in the same ten levels
 * (`character_rates_bracket`): each figure as the share of them it is ahead of. A figure is left out when its group is under the larger of
 * `scarlet.min_characters` and {@see Compare::MIN_GROUP}, or the character has no value for it. A character whose data is flagged implausible has no strip for anyone but its owner.
 */
class PeerStrip
{
    private const int MOST = 99;

    /**
     * @return array{bracket: array{0: int, 1: int}, class: string, ruleset: string|null, cells: list<array{figure: PeerFigure, value: float, percent: int, n: int}>}|null null when no figure remains
     */
    public function handle(Character $character, bool $owner, ?string $ruleset): ?array
    {
        if ($character->level === null || $character->class === null || (! $owner && $character->plausibility !== Character::PLAUSIBLE)) {
            return null;
        }
        $rulesetId = DB::table('sessions')->where('character_id', $character->id)->where('counted', true)->orderByDesc('session_start')->value('ruleset_id');
        if ($rulesetId === null) {
            return null;
        }
        $bracket = intdiv((int) $character->level, 10) * 10;
        $own = $this->own($character->id, (int) $rulesetId, $bracket);
        $rows = DB::table('character_rates_bracket')->where('ruleset_id', $rulesetId)->where('class', $character->class)->where('bracket', $bracket)
            ->where('n', '>=', max((int) config('scarlet.min_characters'), Compare::MIN_GROUP))->get(['metric', 'n', 'cuts'])->keyBy('metric');
        $cells = [];
        foreach (PeerFigure::cases() as $figure) {
            $value = $own[$figure->metric()] ?? null;
            $row = $rows->get($figure->metric());
            if ($value === null || $row === null) {
                continue;
            }
            /** @var list<float> $cuts */
            $cuts = json_decode((string) $row->cuts, true, flags: JSON_THROW_ON_ERROR);
            $percent = $figure->lowerIsBetter() ? 100 - Peers::percent($cuts, $value) : Peers::percent($cuts, $value);
            $cells[] = ['figure' => $figure, 'value' => $value, 'percent' => max(1, min(self::MOST, $percent)), 'n' => (int) $row->n];
        }

        return $cells === [] ? null : ['bracket' => [max(1, $bracket), $bracket + 9], 'class' => $character->class, 'ruleset' => $ruleset, 'cells' => $cells];
    }

    /** @return array<string, float> the character's own figures over what it played in the bracket, by metric; a figure it has no value for is missing */
    private function own(int $characterId, int $rulesetId, int $bracket): array
    {
        $own = [];
        $sessions = DB::table('sessions')->where('character_id', $characterId)->where('counted', true)->where('ruleset_id', $rulesetId)->whereBetween('level_start', [$bracket, $bracket + 9]);
        $total = (clone $sessions)->selectRaw('coalesce(sum(played_ms), 0) as played, coalesce(sum(deaths), 0) as deaths')->first();
        if ($total !== null && (int) $total->played >= Rates::MIN_PLAYED_MS) {
            $hours = (int) $total->played / 3_600_000;
            $worked = DB::table('crafts')->where('character_id', $characterId)->where('counted', true)->whereIn('session_start', (clone $sessions)->select('session_start'))->count()
                + DB::table('gathers')->where('character_id', $characterId)->where('counted', true)->whereIn('session_start', (clone $sessions)->select('session_start'))->count();
            $own[Rates::DEATHS] = (int) $total->deaths / $hours;
            if ($worked > 0) {
                $own[Rates::WORK] = $worked / $hours;
            }
        }
        $levels = DB::table('character_levels')->where('character_id', $characterId)->where('ruleset_id', $rulesetId)->where('counted', true)->where('completed', true)
            ->whereBetween('level', [$bracket, $bracket + 9])->groupBy('level')->selectRaw('max(seconds) as seconds')->pluck('seconds');
        if ($levels->count() >= Rates::MIN_LEVELS) {
            $own[Rates::LEVEL] = $levels->avg() / 3600;
        }

        return $own;
    }
}
