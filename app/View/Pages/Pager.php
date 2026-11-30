<?php

namespace App\View\Pages;

use App\View\Format;
use Closure;

/** The "1 to 10 of 23" line of a paged list with the addresses of the pages around it. */
final class Pager
{
    /**
     * @param  Closure(int): string  $href  the address of a page
     * @return array{line: string, previous: string|null, next: string|null}
     */
    public static function of(int $page, int $per, int $total, int $shown, Closure $href): array
    {
        $first = ($page - 1) * $per;

        return [
            'line' => $shown === 0 ? 'None' : ($first + 1).' to '.($first + $shown).' of '.Format::number($total),
            'previous' => $page > 1 ? $href($page - 1) : null,
            'next' => $first + $shown < $total ? $href($page + 1) : null,
        ];
    }
}
