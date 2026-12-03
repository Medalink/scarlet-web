<?php

namespace App\Actions\Public;

use App\Actions\Account\ShowImportedHistory;
use App\Actions\Feats\BuildCharacterFeats;
use App\Actions\Feats\ShowFeatCatalog;
use App\Actions\Public\Character\CharacterRates;
use App\Actions\Public\Character\GroundedCallouts;
use App\Actions\Public\Character\PeerStrip;
use App\Actions\Public\Character\TimeSplits;
use App\Actions\Public\ClassPage\BuildClassPage;
use App\Actions\Rollups\PlayTimeByWeekday;
use App\Support\ClassPage\Callout;
use App\Support\ClassPage\ClassPage;
use App\Support\HiddenPlayers;
use App\Support\PeerFigure;
use App\View\Character\SessionsSection;
use Illuminate\Support\Facades\DB;

/** Everything the page of one character draws: the overview answer, its feats, its rates against its class, its sessions, its class section and its time. */
class ShowCharacter
{
    public function __construct(
        private readonly CharacterOverview $overview,
        private readonly ShowFeatCatalog $catalog,
        private readonly BuildCharacterFeats $feats,
        private readonly CharacterRates $rates,
        private readonly PeerStrip $peers,
        private readonly BuildClassPage $class,
        private readonly GroundedCallouts $grounded,
        private readonly CharacterBattlegrounds $battlegrounds,
        private readonly TimeSplits $splits,
        private readonly PlayTimeByWeekday $everyone,
        private readonly SessionsSection $sessions,
        private readonly ShowImportedHistory $imported,
        private readonly CharacterGoals $goals,
        private readonly CharacterGear $gear,
        private readonly CharacterStats $stats,
        private readonly HiddenPlayers $hidden,
        private readonly ReadCharacterArmory $armory,
        private readonly ReadCharacterHistory $history,
    ) {}

    /**
     * Null when the character is unknown or private to this viewer. `$viewer` is the account the page is shown to, `$sessions` how many sessions the section lists.
     *
     * @return array{overview: array<string, mixed>, feats: array<string, mixed>, rates: array<string, mixed>|null, peers: array{bracket: array{0: int, 1: int}, class: string, ruleset: string|null, cells: list<array{figure: PeerFigure, value: float, percent: int, n: int}>}|null, class: ClassPage|null, grounded: list<Callout>, battlegrounds: array<string, mixed>|null, splits: array<string, mixed>, everyone: list<array<string, mixed>>, sessions: array<string, mixed>|null, goals: array<string, mixed>, gear: array<int, array{item_id: int|null, enchant_id: int|null, gems: list<int>, tooltip: string|null, name: string|null, gem_names: array<int, string>, item: \stdClass|null}>, stats: array<string, float>, imported: array<string, mixed>|null, player: bool, armory: array<string, mixed>|null, history: array<string, mixed>|null}|null
     */
    public function handle(string $name, ?int $viewer, int $sessions, bool $addons): ?array
    {
        $r = $this->overview->handle($name, $viewer, 1, $addons);
        if ($r === null) {
            return null;
        }
        $character = $r['character'];
        $rulesetId = $r['ruleset']['id'] ?? null;
        $goals = $this->goals->handle($character, (bool) $r['economy']);
        $unlearned = array_merge([], ...array_map(fn (array $skill): array => $skill['names'], array_filter($goals['skills'], fn (array $skill): bool => $skill['unlearned'] !== null)));
        $r['skills'] = array_values(array_filter($r['skills'], fn (array $skill): bool => ! in_array($skill['skill'], $unlearned, true)));
        $feats = $this->feats->handle($character, $this->catalog->handle()['feats'], false, (bool) $r['economy'], (bool) $r['owner']);
        $class = $this->class->handle($character);

        return [
            'overview' => $r,
            'feats' => $feats,
            'rates' => $this->rates->handle($character),
            'peers' => $this->peers->handle($character, (bool) $r['owner'], $r['ruleset']['name'] ?? null),
            'class' => $class,
            'grounded' => $class === null ? [] : $this->grounded->handle($character, $class, $feats['feats'], $r['skills']),
            'battlegrounds' => $this->battlegrounds->handle($character, $viewer),
            'splits' => $this->splits->handle($character->id),
            'everyone' => $rulesetId === null ? [] : $this->everyone->handle($rulesetId),
            'sessions' => $this->sessions->handle($character, $viewer, (bool) $r['economy'], $sessions, $r['days']),
            'goals' => $goals,
            'gear' => $this->gear->handle($character->id),
            'stats' => $this->stats->handle($character->id),
            'imported' => $r['owner'] ? ($this->imported->handle([$character->id])[$character->id] ?? null) : null,
            'player' => $this->hasPlayerPage($character->name),
            'armory' => $this->armory->handle($character->name),
            'history' => $this->history->handle($character->name, $viewer),
        ];
    }

    /** True when `/players/{name}` answers: a combatant has the name and its player did not hide it. */
    private function hasPlayerPage(string $name): bool
    {
        $player = DB::table('combatants')->where('name', $name)->orderByDesc('last_seen_at')->orderByDesc('id')->first(['name', 'guid']);

        return $player !== null && ! $this->hidden->hides((string) $player->name);
    }
}
