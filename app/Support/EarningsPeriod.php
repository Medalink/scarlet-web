<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/** How far back the earnings page reads (docs/DESIGN.md, Your professions). */
enum EarningsPeriod: string
{
    case Week = '7';
    case Month = '30';
    case All = 'all';

    public function label(): string
    {
        return match ($this) {
            self::Week => '7 days',
            self::Month => '30 days',
            self::All => 'All time',
        };
    }

    /** The first instant the period reads: the start of the UTC day N - 1 days before today, so N days means today and the N - 1 days before it; null for all time. */
    public function since(): ?string
    {
        $days = $this->days();

        return $days === null ? null : Carbon::now('UTC')->startOfDay()->subDays($days - 1)->toDateTimeString();
    }

    /** The days a chart of the period spans, null for all time (it spans the days with rows). */
    public function days(): ?int
    {
        return match ($this) {
            self::Week => 7,
            self::Month => 30,
            self::All => null,
        };
    }
}
