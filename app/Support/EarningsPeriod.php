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

    /** The first instant the period reads, as a UTC timestamp string on the hour so reads of one hour share a cache entry; null for all time. */
    public function since(): ?string
    {
        return match ($this) {
            self::Week => Carbon::now('UTC')->subDays(7)->startOfHour()->toDateTimeString(),
            self::Month => Carbon::now('UTC')->subDays(30)->startOfHour()->toDateTimeString(),
            self::All => null,
        };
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
