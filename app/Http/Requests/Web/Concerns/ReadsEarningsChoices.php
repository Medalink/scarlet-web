<?php

namespace App\Http\Requests\Web\Concerns;

use App\Support\EarningsPeriod;
use App\Support\EarningsSort;
use App\Support\PriceBasis;

/**
 * The choices the earnings page and the map's ranked places share, read leniently from the query string: a value the page
 * does not know falls back to its default, so a stale link still opens.
 */
trait ReadsEarningsChoices
{
    private const int MAX_CHARACTER_NAME = 64;

    private const int MAX_PAGE = 100000;

    private function text(string $key): string
    {
        $value = $this->query($key);

        return is_string($value) ? $value : '';
    }

    private function number(string $key): int
    {
        $value = $this->text($key);

        return ctype_digit($value) ? min(self::MAX_PAGE, max(1, (int) $value)) : 1;
    }

    private function period(): EarningsPeriod
    {
        return EarningsPeriod::tryFrom($this->text('days')) ?? EarningsPeriod::Month;
    }

    private function placeSort(): EarningsSort
    {
        $sort = EarningsSort::tryFrom($this->text('sort'));

        return $sort !== null && in_array($sort, EarningsSort::places(), true) ? $sort : EarningsSort::Rate;
    }

    private function priceBasis(): PriceBasis
    {
        return PriceBasis::tryFrom($this->text('prices')) ?? PriceBasis::Now;
    }

    private function characterName(): ?string
    {
        $name = trim($this->text('character'));

        return $name === '' || mb_strlen($name) > self::MAX_CHARACTER_NAME ? null : $name;
    }
}
