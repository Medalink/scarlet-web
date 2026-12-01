<?php

namespace App\Support;

/** The level of the character at the window, in brackets of ten from 10; 60 is level 60 and over. */
enum FarmingLevel: string
{
    case L10 = '10-19';
    case L20 = '20-29';
    case L30 = '30-39';
    case L40 = '40-49';
    case L50 = '50-59';
    case L60 = '60';

    public function lowest(): int
    {
        return (int) $this->value;
    }

    public function highest(): ?int
    {
        return $this === self::L60 ? null : $this->lowest() + 9;
    }

    public function label(): string
    {
        return $this === self::L60 ? '60' : $this->lowest().' to '.$this->highest();
    }
}
