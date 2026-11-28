<?php

namespace App\Support;

/** What one session's skills list showed: the skill lines of its baseline, the lines that changed after it and its header rows. */
final class SkillBaseline
{
    public int $at = 0;

    /** @var array<int, true> */
    public array $ids = [];

    /** @var array<int, true> */
    public array $categories = [];

    /** @var array<int, true> */
    public array $changed = [];

    /** @var list<array{name: string, collapsed: bool, categories: list<int>}> */
    public array $headers = [];
}
