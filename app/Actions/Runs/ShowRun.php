<?php

namespace App\Actions\Runs;

use App\Actions\Public\VisibleCharacter;
use App\Models\Character;
use Carbon\CarbonImmutable;

/** What the page of one dungeon or raid run of a character needs. */
class ShowRun
{
    public function __construct(
        private readonly VisibleCharacter $visible,
        private readonly FindRun $find,
        private readonly RunStrip $strip,
        private readonly RunSplits $splits,
    ) {}

    /**
     * Null when the character is unknown or not visible to the viewer, and when it has no counted run beginning at `$at`: the three cannot be told apart.
     *
     * @return array{character: Character, run: array{at: CarbonImmutable, end_at: CarbonImmutable, character_id: int, instance_id: int, ruleset_id: int, name: string|null, level: int|null, seconds: float, bosses: int, deaths: int}, strip: array{bracket: string|null, runs: int, faster: int|null, fewerDeaths: int|null, reason: string|null}, splits: list<array{encounter_id: int|null, name: string, seconds: float, median: float|null, top: float|null}>}|null
     */
    public function handle(string $name, int $at, ?int $viewerAccountId): ?array
    {
        $character = $this->visible->handle($name, $viewerAccountId);
        if ($character === null) {
            return null;
        }
        $run = $this->find->handle($character->id, $at);
        if ($run === null) {
            return null;
        }

        return ['character' => $character, 'run' => $run, 'strip' => $this->strip->handle($run), 'splits' => $this->splits->handle($run)];
    }
}
