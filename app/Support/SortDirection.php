<?php

namespace App\Support;

enum SortDirection: string
{
    case Asc = 'asc';
    case Desc = 'desc';

    public function flip(): self
    {
        return $this === self::Asc ? self::Desc : self::Asc;
    }

    /** 1 or -1, what a numeric sort key is multiplied by so one `desc` order serves both directions. */
    public function sign(): int
    {
        return $this === self::Asc ? -1 : 1;
    }
}
