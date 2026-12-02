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
        private readonly RunWipes $wipes,
        private readonly RunCombat $combat,
        private readonly RunRoute $route,
        private readonly RunFloors $floors,
        private readonly RunDeaths $deaths,
        private readonly RunShared $shared,
        private readonly RunSharedLoot $sharedLoot,
        private readonly RunFights $fights,
    ) {}

    /**
     * Null when the character is unknown or not visible to the viewer, and when it has no counted run beginning at `$at`: the three cannot be told apart.
     *
     * @return array{character: Character, run: array{at: CarbonImmutable, end_at: CarbonImmutable, character_id: int, instance_id: int, ruleset_id: int, name: string|null, level: int|null, seconds: float, bosses: int, deaths: int, run_token: string|null, wing: string|null, wipes: int|null}, strip: array{bracket: string|null, runs: int, faster: int|null, fewerDeaths: int|null, reason: string|null}, splits: list<array{encounter_id: int|null, name: string, seconds: float, fight: float|null, median: float|null, top: float|null}>, wipes: list<array{encounter_id: int, name: string|null, wipes: int, best: float|null}>, combat: list<array{meter: string, total: int, best: int, fights: int, fight_ms: int}>, route: list<string>, floors: list<array{label: string, src: string, width: int, height: int, credit: string|null, pins: list<array{n: int, left: float, top: float, label: string, kills: int}>}>, deaths: list<array{seconds: float, killer: string|null, before: string|null}>, shared: array{members: list<array{character_id: int, name: string|null, at: CarbonImmutable, end_at: CarbonImmutable, self: bool, public: bool, economy: bool}>, bosses: list<array{name: string, encounter_id: int|null, seconds: int}>}, loot: array{loot: list<array{member: string, href: string, item_id: int, name: string, quantity: int, copper: int|null}>, moreLoot: int, rolls: list<array{item_id: int, name: string, winner: string, type: string|null, roll: int|null}>, credit: bool}, fights: list<array<string, mixed>>}|null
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

        $splits = $this->splits->handle($run);
        $shared = $this->shared->handle($run);

        return [
            'character' => $character,
            'run' => $run,
            'strip' => $this->strip->handle($run),
            'splits' => $splits,
            'wipes' => $this->wipes->handle($run),
            'combat' => $this->combat->handle($run),
            'route' => $this->route->handle($run),
            'floors' => $this->floors->handle([...$run, 'name' => $run['name'] ?? 'Instance '.$run['instance_id']]),
            'deaths' => $this->deaths->handle($run, $splits),
            'shared' => $shared,
            'loot' => $this->sharedLoot->handle($shared['members']),
            'fights' => $this->fights->handle($character->id, $run['at'], $run['end_at']),
        ];
    }
}
