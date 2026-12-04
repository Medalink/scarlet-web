<?php

namespace App\Actions\Public\Character;

use App\Actions\Rollups\RebuildCharacterRates as Rates;
use App\Models\Character;
use Illuminate\Support\Facades\DB;

/** The character's own figures at its levels beside the 10th to 90th percentile of its class and ruleset there (`character_rates_bracket`). */
class LevellingRates
{
    private const array METRICS = [Rates::XP, Rates::KILLS, Rates::DEATHS, Rates::QUESTS, Rates::MILES, Rates::JUMPS];

    public function __construct(private readonly OwnRates $own) {}

    /**
     * A figure is left out when the character has no value for it or its group is under `$min` characters.
     *
     * @return list<array{key: string, you: float, p10: float, p25: float, p50: float, p75: float, p90: float, n: int}>
     */
    public function handle(Character $character, int $rulesetId, int $min): array
    {
        if ($character->level === null || $character->class === null) {
            return [];
        }
        $bracket = intdiv((int) $character->level, 10) * 10;
        $you = $this->own->handle($character->id, $rulesetId, $bracket);
        $rows = DB::table('character_rates_bracket')->where('ruleset_id', $rulesetId)->where('class', $character->class)->where('bracket', $bracket)
            ->where('n', '>=', $min)->get(['metric', 'n', 'cuts'])->keyBy('metric');
        $figures = [];
        foreach (self::METRICS as $metric) {
            $row = $rows->get($metric);
            if (! isset($you[$metric]) || $row === null) {
                continue;
            }
            /** @var list<float> $list */
            $list = json_decode((string) $row->cuts, true, flags: JSON_THROW_ON_ERROR);
            $figures[] = ['key' => $metric, 'you' => $you[$metric], 'p10' => $list[CharacterRates::CUTS['p10']], 'p25' => $list[CharacterRates::CUTS['p25']], 'p50' => $list[CharacterRates::CUTS['p50']], 'p75' => $list[CharacterRates::CUTS['p75']], 'p90' => $list[CharacterRates::CUTS['p90']], 'n' => (int) $row->n];
        }

        return $figures;
    }
}
