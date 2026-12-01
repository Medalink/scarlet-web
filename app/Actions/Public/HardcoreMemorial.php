<?php

namespace App\Actions\Public;

use App\Support\PlayerClass;

class HardcoreMemorial
{
    public function __construct(
        private readonly HardcoreLifeTable $lifeTable,
        private readonly HardcoreDeaths $notices,
    ) {}

    /**
     * What /hardcore-deaths shows: the life table of the uploaders' hardcore characters (narrowed to a class when one is
     * given) and the counts of the server's death notices, which name no one.
     *
     * @return array{table: list<array{level: int, reached: int, died: int}>, notices: array{levels: array<int, int>, days: array<string, int>, unknown_level: int, total: int}}
     */
    public function handle(?PlayerClass $class): array
    {
        return ['table' => $this->lifeTable->handle($class), 'notices' => $this->notices->handle()];
    }
}
