<?php

namespace App\Actions\Public;

use App\Actions\Feats\ShowCharacterFeats;
use App\Models\Character;
use App\Support\Compare\Comparison;
use App\Support\Compare\Figure;
use App\Support\Compare\Mode;
use App\Support\Compare\Side;
use App\Support\MergedRuns;
use App\Support\XpSource;
use App\View\Format;
use Illuminate\Support\Facades\DB;

/**
 * Two characters side by side (`/compare?a=&b=`, DESIGN.md Pages). Only a character the public may see is read, whoever asks, so the
 * answer never depends on the viewer; a name that is private or unknown is a side that was not found.
 */
class CompareCharacters
{
    private const int TOP_LEVEL = 60;

    public function __construct(
        private readonly VisibleCharacter $visible,
        private readonly ShowCharacterFeats $feats,
    ) {}

    public function handle(string $a, string $b): Comparison
    {
        $characters = [$this->find($a), $this->find($b)];
        $sides = array_map(fn (?Character $character): Side => $character === null
            ? new Side(false, '')
            : new Side(true, Format::characterName($character->name), '/c/'.rawurlencode($character->name), (string) $character->class, $character->name), $characters);
        [$first, $second] = $characters;
        if ($first === null || $second === null) {
            return new Comparison(Mode::Characters, $sides, []);
        }
        $economy = $first->show_economy && $second->show_economy;
        $rows = [
            Figure::Levels->value => [$this->levels($first), $this->levels($second)],
            Figure::Xp->value => [$this->xp($first), $this->xp($second)],
            Figure::Gold->value => $economy ? [$this->gold($first), $this->gold($second)] : [[], []],
            Figure::Feats->value => $this->featTiers($first, $second, $economy),
            Figure::Dungeons->value => $this->dungeons($first, $second),
        ];

        return new Comparison(Mode::Characters, $sides, array_filter($rows, fn (array $pair): bool => $pair[0] !== [] && $pair[1] !== []));
    }

    /** The character of a name when it is public, with the columns the figures read. */
    private function find(string $name): ?Character
    {
        $visible = $this->visible->handle($name, null);

        return $visible === null ? null : Character::query()->find($visible->id, ['id', 'name', 'class', 'show_economy', 'plausibility', 'pinned_feats']);
    }

    /** @return list<array{at: int, value: float}> */
    private function levels(Character $character): array
    {
        $rows = DB::table('character_levels')->where('character_id', $character->id)->where('counted', true)->whereBetween('level', [1, self::TOP_LEVEL])
            ->orderBy('level')->get(['level', 'before_seconds'])
            ->map(fn (object $row): array => ['at' => (int) $row->level, 'value' => (float) $row->before_seconds])->all();

        return array_values($rows);
    }

    /** @return list<array{at: string, value: float}> */
    private function xp(Character $character): array
    {
        $by = DB::table('xp_gains')->where('character_id', $character->id)->where('counted', true)->groupBy('source')->selectRaw('source, sum(amount) as xp')->pluck('xp', 'source');
        $total = (float) $by->sum();
        if ($total <= 0) {
            return [];
        }

        return array_map(fn (XpSource $source): array => ['at' => $source->label(), 'value' => (float) ($by[$source->value] ?? 0) / $total], XpSource::cases());
    }

    /**
     * The balance the character last held at each level. Raw SQL for the last value of each group (`array_agg` ordered by time); it binds no value.
     *
     * @return list<array{at: int, value: float}>
     */
    private function gold(Character $character): array
    {
        $rows = DB::table('money_changes')->where('character_id', $character->id)->where('counted', true)->whereNotNull('balance')->whereBetween('level', [1, self::TOP_LEVEL])
            ->groupBy('level')->orderBy('level')->selectRaw('level, (array_agg(balance order by at desc))[1] as balance')->get()
            ->map(fn (object $row): array => ['at' => (int) $row->level, 'value' => (float) $row->balance])->all();

        return array_values($rows);
    }

    /**
     * The tier of each feat that either character has earned, as a stranger reads the feats: a flagged character has none and the gold feats count
     * only when both owners show economy.
     *
     * @return array{0: list<array{at: string, value: float}>, 1: list<array{at: string, value: float}>}
     */
    private function featTiers(Character $first, Character $second, bool $economy): array
    {
        $tiers = [];
        foreach ([$first, $second] as $side => $character) {
            foreach ($this->feats->handle($character, $economy, false) as $feat) {
                $tiers[$feat['name']][$side] = (float) $feat['tier'];
            }
        }
        $held = array_filter($tiers, fn (array $pair): bool => max($pair) >= 1);
        $rows = [[], []];
        foreach ($held as $name => $pair) {
            foreach ([0, 1] as $side) {
                $rows[$side][] = ['at' => (string) $name, 'value' => $pair[$side] ?? 0.0];
            }
        }

        return [$rows[0], $rows[1]];
    }

    /**
     * Best and median time inside, for each dungeon both characters ran.
     *
     * @return array{0: list<array{at: string, value: float, second: float}>, 1: list<array{at: string, value: float, second: float}>}
     */
    private function dungeons(Character $first, Character $second): array
    {
        $times = [];
        $names = [];
        foreach (MergedRuns::query()->whereIn('character_id', [$first->id, $second->id])->get(['instance_id', 'character_id', 'inside', 'name']) as $run) {
            $instance = (int) $run->instance_id;
            $times[$instance][(int) $run->character_id][] = (float) $run->inside;
            $names[$instance] ??= is_string($run->name) && $run->name !== '' ? $run->name : 'Instance '.$instance;
        }
        $shared = array_filter($times, fn (array $byCharacter): bool => isset($byCharacter[$first->id], $byCharacter[$second->id]));
        asort($names);
        $rows = [[], []];
        foreach ($names as $instance => $name) {
            if (! isset($shared[$instance])) {
                continue;
            }
            foreach ([$first, $second] as $side => $character) {
                $clears = $shared[$instance][$character->id];
                sort($clears);
                $rows[$side][] = ['at' => $name, 'value' => $clears[0], 'second' => $this->median($clears)];
            }
        }

        return [$rows[0], $rows[1]];
    }

    /** @param  non-empty-list<float>  $sorted */
    private function median(array $sorted): float
    {
        $middle = intdiv(count($sorted), 2);

        return count($sorted) % 2 === 1 ? $sorted[$middle] : ($sorted[$middle - 1] + $sorted[$middle]) / 2;
    }
}
