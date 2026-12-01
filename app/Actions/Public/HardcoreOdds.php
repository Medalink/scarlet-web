<?php

namespace App\Actions\Public;

use App\View\Format;

class HardcoreOdds
{
    /**
     * The odds that a hardcore character at `$level` reaches level 60: the product, over the levels from `$level` to
     * 59, of one minus the share of the characters that reached the level and died at it (docs/DESIGN.md, Hardcore
     * memorial). With too few characters at `$level`, or a later level none has reached, there are no odds and
     * `reason` says why.
     *
     * @param  list<array{level: int, reached: int, died: int}>  $table  the life table, levels 1 to 59
     * @return array{odds: float|null, reached: int, reason: string|null}
     */
    public function handle(array $table, int $level): array
    {
        $rows = array_values(array_filter($table, fn (array $row): bool => $row['level'] >= $level));
        $reached = $rows[0]['reached'] ?? 0;
        $least = (int) config('scarlet.min_characters');
        if ($reached < $least) {
            return ['odds' => null, 'reached' => $reached, 'reason' => 'Fewer than '.Format::count($least, 'character').' '.($least === 1 ? 'has' : 'have').' reached level '.$level.', too few to work out odds.'];
        }

        $odds = 1.0;
        foreach ($rows as $row) {
            if ($row['reached'] === 0) {
                return ['odds' => null, 'reached' => $reached, 'reason' => 'No character has reached level '.$row['level'].', so odds from level '.$level.' cannot be worked out.'];
            }
            $odds *= 1 - $row['died'] / $row['reached'];
        }

        return ['odds' => $odds, 'reached' => $reached, 'reason' => null];
    }
}
