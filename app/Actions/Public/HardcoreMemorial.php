<?php

namespace App\Actions\Public;

use App\Support\PlayerClass;

class HardcoreMemorial
{
    public function __construct(
        private readonly HardcoreLifeTable $lifeTable,
        private readonly HardcoreDeaths $notices,
        private readonly HardcoreOdds $odds,
        private readonly HardcoreKillers $killers,
        private readonly HardcoreFallen $fallen,
    ) {}

    /**
     * What /hardcore-deaths shows: the life table of the uploaders' hardcore characters (narrowed to a class when one is
     * given), the odds from a level and the killers there when a level is asked, and the counts of the server's death
     * notices, which name no one, and the newest public fallen characters for the Death Replay cards.
     *
     * @return array{table: list<array{level: int, reached: int, died: int}>, odds: array{odds: float|null, reached: int, reason: string|null}|null, killers: array{from: int, to: int, rows: list<array{kind: string, killer: string, npc_id: int|null, deaths: int, characters: int}>}|null, fallen: list<array{name: string, class: string|null, race: string|null, level: int|null, zone: string|null, killer: string|null, at: string}>, notices: array{levels: array<int, int>, days: array<string, int>, unknown_level: int, total: int}}
     */
    public function handle(?PlayerClass $class, ?int $level): array
    {
        $table = $this->lifeTable->handle($class);

        return [
            'table' => $table,
            'odds' => $level === null ? null : $this->odds->handle($table, $level),
            'killers' => $level === null ? null : $this->killers->handle($class, $level),
            'fallen' => $this->fallen->handle(),
            'notices' => $this->notices->handle(),
        ];
    }
}
