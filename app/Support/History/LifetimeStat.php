<?php

namespace App\Support\History;

use App\Actions\Public\QuestRecord;
use App\Actions\Public\ReadCharacterArmory;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** A running total both Scarlet and Blizzard count: where Blizzard keeps it and which of Scarlet's counted rows are it. */
enum LifetimeStat: string
{
    case Kills = 'kills';
    case Quests = 'quests';
    case Deaths = 'deaths';

    /** Blizzard's statistic id. */
    public function statistic(): int
    {
        return match ($this) {
            self::Kills => ReadCharacterArmory::STAT_KILLS,
            self::Quests => ReadCharacterArmory::STAT_QUESTS,
            self::Deaths => ReadCharacterArmory::STAT_DEATHS,
        };
    }

    /** The counted rows of the character that make up Scarlet's total: creatures killed, quests turned in, deaths. */
    public function rows(int $characterId): Builder
    {
        $rows = match ($this) {
            self::Kills => DB::table('kills')->where('player', false),
            self::Quests => DB::table('quest_events')->where('event', QuestRecord::TURNED_IN),
            self::Deaths => DB::table('deaths'),
        };

        return $rows->where('character_id', $characterId)->where('counted', true);
    }
}
