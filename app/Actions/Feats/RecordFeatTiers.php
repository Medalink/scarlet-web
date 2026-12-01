<?php

namespace App\Actions\Feats;

use App\Events\FeatTierReached;
use App\Support\Discord\DiscordEvent;
use App\Support\Discord\FactAge;
use App\Support\Feat;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Runs the feat count of a character and notes what it changed. A feat that holds a higher tier afterwards than before gets one
 * `feat_events` row (the tier it holds now, the tier it held and the oldest session decoded since the last count, null when none was). Only the
 * refresh calls it, so a catalog change, which stores counts on its own, writes no event. The feat score is set by `StoreCharacterFeats`.
 */
class RecordFeatTiers
{
    /**
     * A tier of `DiscordEvent::FEAT_TIERS` newly held is published as `FeatTierReached` for the webhooks that want it,
     * except in a backfill recount, which announces nothing. Age is judged by the oldest session decoded since the last
     * count, so a first count over old history and a count that saw no new session announce nothing.
     *
     * @param  Closure(): void  $count  stores the counts of the character
     */
    public function handle(int $characterId, Closure $count, bool $backfill = false): void
    {
        $before = $this->held($characterId);
        $countedAt = DB::table('character_feats')->where('character_id', $characterId)->max('updated_at');
        $count();
        $after = $this->held($characterId);

        $session = DB::table('sessions')->where('character_id', $characterId)
            ->when($countedAt !== null, fn ($query) => $query->where('updated_at', '>', $countedAt))
            ->min('session_start');
        $now = now();
        $events = [];
        foreach ($after as $key => $tier) {
            $from = $before[$key] ?? 0;
            if ($tier > $from) {
                $events[] = ['character_id' => $characterId, 'feat' => $key, 'tier' => $tier, 'from_tier' => $from, 'session_start' => $session === null ? null : (int) $session, 'at' => $now];
            }
        }

        if ($events === []) {
            return;
        }
        DB::table('feat_events')->insert($events);
        if (! $backfill) {
            $this->announce($events);
        }
    }

    /** @param list<array{character_id: int, feat: string, tier: int, from_tier: int, session_start: int|null, at: Carbon}> $events */
    private function announce(array $events): void
    {
        foreach ($events as $event) {
            if ($event['session_start'] !== null && in_array($event['tier'], DiscordEvent::FEAT_TIERS, true) && FactAge::fresh($event['session_start'])) {
                FeatTierReached::dispatch($event['character_id'], $event['feat'], $event['tier'], $event['session_start'], $event['at']->getTimestamp());
            }
        }
    }

    /** @return array<string, int> the tier each stored feat of the character holds, by feat key */
    private function held(int $characterId): array
    {
        $held = [];
        foreach (DB::table('character_feats')->where('character_id', $characterId)->pluck('value', 'feat') as $key => $value) {
            $feat = Feat::tryFrom((string) $key);
            if ($feat !== null) {
                $held[$feat->value] = $feat->held((float) $value);
            }
        }

        return $held;
    }
}
