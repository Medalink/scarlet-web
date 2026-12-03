<?php

namespace App\Support\History;

use App\Support\PlayerClass;
use Illuminate\Support\Carbon;

/**
 * What the site knows of the character a history is read for, and what an achievement is tested against: its class and
 * level, the skill it holds in each profession, and the times Scarlet saw it reach each level.
 */
final readonly class HistorySubject
{
    /**
     * @param  array<int, int>  $skills  profession id to skill, from the latest snapshot
     * @param  array<int, Carbon>  $levelTimes  level to the time Scarlet saw the character reach it
     */
    public function __construct(
        public ?PlayerClass $class,
        public ?int $level,
        public array $skills,
        public array $levelTimes,
    ) {}
}
