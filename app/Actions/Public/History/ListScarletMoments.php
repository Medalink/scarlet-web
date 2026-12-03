<?php

namespace App\Actions\Public\History;

use App\Models\Character;
use App\Support\Battlenet\AchievementKind;
use App\Support\History\HistoryEvent;
use App\Support\History\HistoryScope;
use App\Support\History\HistorySource;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * What Scarlet itself recorded of a character's levels: the first time it saw the character, and the time of each
 * level-up into a level it watched (`character_levels`, one row for the start of each level; the level the character
 * was first seen at has none, and level 1 is the start of the character, not a level reached).
 *
 * @phpstan-import-type Event from HistoryEvent
 */
class ListScarletMoments
{
    /**
     * @return array{events: list<Event>, levels: array<int, Carbon>} `levels` is the level to the time Scarlet saw it reached
     */
    public function handle(?Character $character): array
    {
        if ($character === null) {
            return ['events' => [], 'levels' => []];
        }
        $events = [];
        $levels = [];
        if ($character->first_seen_at !== null) {
            $first = $character->first_level;
            $events[] = HistoryEvent::make(
                Carbon::instance($character->first_seen_at)->utc(), HistoryEvent::FIRST_SEEN, $first === null ? 'First seen by Scarlet' : 'First seen by Scarlet at level '.$first,
                $first, HistorySource::Scarlet, HistoryScope::Character,
            );
        }
        $rows = DB::table('character_levels')->where('character_id', $character->id)->where('counted', true)->where('level', '>', 1)
            ->groupBy('level')->orderBy('level')->selectRaw('level, min(at) as at')->get();
        foreach ($rows as $row) {
            $at = Carbon::parse((string) $row->at)->utc();
            $levels[(int) $row->level] = $at;
            $events[] = HistoryEvent::make($at, AchievementKind::Level, 'Reached level '.$row->level, (int) $row->level, HistorySource::Scarlet, HistoryScope::Character);
        }

        return ['events' => $events, 'levels' => $levels];
    }
}
