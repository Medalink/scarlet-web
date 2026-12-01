<?php

namespace App\Actions\Discord;

use App\Events\HardcoreCharacterDied;
use App\Events\LevelMilestoneReached;
use App\Models\Character;
use App\Models\DiscordWebhook;
use App\Models\Ruleset;
use App\Models\RulesetKind;
use App\Support\Discord\DiscordEvent;
use App\Support\Discord\FactAge;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class AnnounceSessionFacts
{
    public function __construct(private readonly FindDungeonBests $dungeons) {}

    /**
     * Find what a decoded session holds that a webhook may announce and publish it as events: a level of
     * `DiscordEvent::LEVELS` reached, a personal best in a dungeon, a death under the Hardcore ruleset. Called after the
     * decode has committed. Nothing is looked for unless the character's account has an enabled webhook that wants it,
     * or when the session is older than `scarlet.discord.max_age_hours`. Finding a fact again publishes it again; the
     * ledger of `PostFactToDiscord` makes it go out once.
     */
    public function handle(int $characterId, int $sessionStart): void
    {
        if (! FactAge::fresh($sessionStart)) {
            return;
        }
        $accountId = Character::query()->whereKey($characterId)->value('account_id');
        if ($accountId === null) {
            return;
        }
        $wanted = DiscordWebhook::query()->enabled()->where('account_id', $accountId)->get(['id', 'events'])
            ->flatMap(fn (DiscordWebhook $webhook): array => $webhook->events)->unique()->all();

        if (in_array(DiscordEvent::Level->value, $wanted, true)) {
            $this->levels($characterId, $sessionStart);
        }
        if (in_array(DiscordEvent::Dungeon->value, $wanted, true)) {
            foreach ($this->dungeons->handle($characterId, $sessionStart) as $event) {
                event($event);
            }
        }
        if (in_array(DiscordEvent::HardcoreDeath->value, $wanted, true)) {
            $this->deaths($characterId, $sessionStart);
        }
    }

    private function levels(int $characterId, int $sessionStart): void
    {
        $dings = DB::table('level_ups')->where('character_id', $characterId)->where('session_start', $sessionStart)
            ->where('counted', true)->where('ding', true)->whereIn('reached', DiscordEvent::LEVELS)
            ->groupBy('reached')->selectRaw('reached, min(at) as at')->get();
        foreach ($dings as $ding) {
            LevelMilestoneReached::dispatch($characterId, (int) $ding->reached, Carbon::parse($ding->at)->getTimestamp(), $sessionStart);
        }
    }

    private function deaths(int $characterId, int $sessionStart): void
    {
        $deaths = DB::table('deaths')->where('character_id', $characterId)->where('session_start', $sessionStart)->where('counted', true)
            ->orderBy('at')->selectRaw('at, level, ruleset_id, (select z.name from zones z where z.id = deaths.zone_id) as zone')->get();
        if ($deaths->isEmpty()) {
            return;
        }
        $hardcore = Ruleset::query()->whereIn('id', $deaths->pluck('ruleset_id')->unique()->all())->get()
            ->filter(fn (Ruleset $ruleset): bool => $ruleset->kind() === RulesetKind::Hardcore)->pluck('id')->all();
        foreach ($deaths as $death) {
            if (in_array((int) $death->ruleset_id, $hardcore, true)) {
                HardcoreCharacterDied::dispatch($characterId, Carbon::parse($death->at)->getTimestamp(), $death->level === null ? null : (int) $death->level, $death->zone, $sessionStart);
            }
        }
    }
}
