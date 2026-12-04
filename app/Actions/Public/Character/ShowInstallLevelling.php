<?php

namespace App\Actions\Public\Character;

use App\Actions\Rollups\LevellingCurve;
use App\Actions\Rollups\TimePerLevel;
use App\Models\Character;
use App\Models\Install;
use App\Models\Ruleset;
use App\Models\RulesetKind;
use App\Support\Board;
use App\Support\BoardQuery;
use App\View\Sc\Compare;
use Illuminate\Support\Facades\DB;

/**
 * What the app's Levelling tab sets a character against: the time other characters took to reach and spend each level, the XP an hour, kills an hour and
 * the rest of the characters of its class at its levels, the deaths, work and time a level it is ahead of, the XP an hour by zone, and the places it would hold on the
 * fastest-to-level boards. The characters are the install's own, private ones too. Every section is an empty list when too few characters stand behind it.
 */
class ShowInstallLevelling
{
    private const array BOARDS = [Board::FastestTo20, Board::FastestTo40, Board::FastestTo60];

    public function __construct(
        private readonly LevellingCurve $curve,
        private readonly TimePerLevel $spent,
        private readonly LevellingRates $rates,
        private readonly PeerStrip $peers,
        private readonly LevellingZones $zones,
        private readonly BoardQuery $boards,
    ) {}

    /**
     * Null for `character` when the install does not own the name. The ruleset is that of the character's latest counted session, and null with every
     * section empty while it has none.
     *
     * @return array<string, mixed>
     */
    public function handle(Install $install, string $name): array
    {
        $character = Character::query()->ownedBy($install)->where('characters.name_key', Character::keyFor($name))->first();
        if ($character === null) {
            return ['character' => null];
        }
        $rulesetId = DB::table('sessions')->where('character_id', $character->id)->where('counted', true)->orderByDesc('session_start')->value('ruleset_id');
        $ruleset = $rulesetId === null ? null : Ruleset::query()->find((int) $rulesetId);
        $bracket = $character->level === null ? null : intdiv((int) $character->level, 10) * 10;
        $head = [
            'character' => $character->name,
            'ruleset' => $ruleset === null ? null : ['name' => $ruleset->label(), 'hardcore' => $ruleset->kind() === RulesetKind::Hardcore],
            'class' => $character->class,
            'level' => $character->level,
            'bracket' => $bracket === null ? null : [max(1, $bracket), $bracket + 9],
        ];
        if ($ruleset === null) {
            return $head + ['reach' => [], 'spent' => [], 'rates' => [], 'peers' => [], 'zones' => [], 'boards' => []];
        }
        $min = max((int) config('scarlet.min_characters'), Compare::MIN_GROUP);

        return $head + [
            'reach' => array_map($this->quartiles(...), $this->curve->handle($ruleset->id)),
            'spent' => array_map($this->quartiles(...), $this->spent->handle($ruleset->id)),
            'rates' => array_map(fn (array $figure): array => array_map(fn (mixed $value): mixed => is_float($value) ? round($value, 2) : $value, $figure), $this->rates->handle($character, $ruleset->id, $min)),
            'peers' => $this->peerCells($character),
            'zones' => $bracket === null || $character->class === null ? [] : $this->zones->handle($character->class, $ruleset->id, $bracket, $min),
            'boards' => $this->places($character, $ruleset->id, $min),
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{level: int, characters: int, q1: int, median: int, q3: int}
     */
    private function quartiles(array $row): array
    {
        return [
            'level' => (int) $row['level'],
            'characters' => (int) $row['characters'],
            'q1' => (int) round((float) $row['q1']),
            'median' => (int) round((float) $row['median']),
            'q3' => (int) round((float) $row['q3']),
        ];
    }

    /** @return list<array{key: string, value: float, percent: int, n: int}> */
    private function peerCells(Character $character): array
    {
        $strip = $this->peers->handle($character, true, null);

        return $strip === null ? [] : array_map(
            fn (array $cell): array => ['key' => $cell['figure']->metric(), 'value' => round($cell['value'], 2), 'percent' => $cell['percent'], 'n' => $cell['n']],
            $strip['cells'],
        );
    }

    /** @return list<array{level: int, place: int, total: int, seconds: int}> */
    private function places(Character $character, int $rulesetId, int $min): array
    {
        $reached = DB::table('character_levels')->where('character_id', $character->id)->where('ruleset_id', $rulesetId)->where('counted', true)->where('xp_off_reach', false)
            ->whereIn('level', array_map(fn (Board $board): int => (int) $board->level(), self::BOARDS))->whereNotNull('before_seconds')
            ->groupBy('level')->selectRaw('level, min(before_seconds) as seconds')->pluck('seconds', 'level');
        $places = [];
        foreach (self::BOARDS as $board) {
            $seconds = $reached->get($board->level());
            if ($seconds === null) {
                continue;
            }
            $standing = $this->boards->standingAt($board, $rulesetId, (int) $seconds, $character->id);
            if ($standing['total'] >= $min) {
                $places[] = ['level' => (int) $board->level(), 'place' => $standing['place'], 'total' => $standing['total'], 'seconds' => (int) $seconds];
            }
        }

        return $places;
    }
}
