<?php

namespace App\Actions\Sessions;

use App\Actions\Runs\ListSessionRuns;
use App\Models\Character;
use App\Support\Recap\Runs;

/** What the page of one session needs: the character, the recap of its run, and the runs before and after it. */
class ShowSession
{
    public const int MIN_PLAYED_MS = 60_000;

    public function __construct(private readonly BuildRecap $recap, private readonly ListSessionRuns $runs) {}

    /**
     * Null when the character or the piece is unknown, and when the viewer may not see session pages: they are public when the owner made the character
     * public and kept the sessions switch on, and always shown to the owner. Money is in the recap for the owner, or when the owner shows the economy.
     * A piece inside a run answers its run: `recap.start` is the run's first piece, and differs from `$start`.
     *
     * @return array{character: Character, recap: array<string, mixed>, owner: bool, economy: bool, runs: list<array{at: int, name: string, seconds: float, bosses: int, deaths: int}>}|null
     */
    public function handle(string $name, int $start, ?int $viewerAccountId): ?array
    {
        $character = Character::query()->where('name_key', Character::keyFor($name))->first();
        if ($character === null) {
            return null;
        }
        $owner = $viewerAccountId !== null && $character->account_id === $viewerAccountId;
        if (! $character->sessionsVisibleTo($viewerAccountId)) {
            return null;
        }
        $economy = $owner || $character->show_economy;
        $recap = $this->recap->handle($character, $start, $economy);
        if ($recap === null) {
            return null;
        }
        $first = $recap['start'];
        $recap['links'] = [
            'page' => '/c/'.rawurlencode($character->name).'/sessions/'.$first,
            'earlier' => Runs::neighbour($character->id, $first, false, self::MIN_PLAYED_MS),
            'later' => Runs::neighbour($character->id, $first, true, self::MIN_PLAYED_MS),
        ];

        return ['character' => $character, 'recap' => $recap, 'owner' => $owner, 'economy' => $economy, 'runs' => $this->runs->handle($character->id, $first, $recap['end'])];
    }
}
