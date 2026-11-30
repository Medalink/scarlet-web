<?php

namespace App\Support\Recap;

use App\Support\FactTable;
use App\Support\RateKind;
use Illuminate\Support\Carbon;

/** The small columns under the figure of the hero band: what came in over the run, in equal slices of its span. */
final class BandColumns
{
    public const int COUNT = 24;

    /**
     * The XP of a run in each slice for an XP rate, the copper that came in for a gold rate. No column is drawn from a run that took no time.
     *
     * @param  non-empty-list<int>  $starts  the starts of the main character's pieces
     * @return list<int>
     */
    public static function read(int $character, array $starts, int $end, RateKind $kind): array
    {
        $scope = new Scope($character, $starts);
        $span = $end - $scope->start;
        if ($span < 1) {
            return [];
        }
        $columns = array_fill(0, self::COUNT, 0);
        foreach (self::rows($scope, $kind) as [$at, $amount]) {
            $seconds = Carbon::parse($at)->getTimestamp() - $scope->start;
            $columns[min(self::COUNT - 1, max(0, intdiv($seconds * self::COUNT, $span)))] += $amount;
        }

        return $columns;
    }

    /** @return iterable<array{0: string, 1: int}> */
    private static function rows(Scope $scope, RateKind $kind): iterable
    {
        if ($kind === RateKind::Xp) {
            foreach ($scope->rows(FactTable::XpGains->value)->get(['at', 'amount']) as $row) {
                yield [(string) $row->at, (int) $row->amount];
            }

            return;
        }
        foreach ($scope->rows(FactTable::MoneyChanges->value)->where('src', FactTable::MONEY_LINE)->where('earned', '>', 0)->get(['at', 'earned']) as $row) {
            yield [(string) $row->at, (int) $row->earned];
        }
    }
}
