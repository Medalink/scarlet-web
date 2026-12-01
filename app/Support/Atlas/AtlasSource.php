<?php

namespace App\Support\Atlas;

use App\Actions\Public\QuestRecord;

/** A fact table whose earliest counted row says when an item, a creature or a quest was first recorded. */
enum AtlasSource: string
{
    case LootDrops = 'loot_drops';
    case ItemFlows = 'item_flows';
    case Crafts = 'crafts';
    case Sightings = 'creature_sightings';
    case Accepts = 'quest_events';

    /** The column that names the thing, each indexed with `at`. */
    public function key(): string
    {
        return match ($this) {
            self::LootDrops, self::ItemFlows, self::Crafts => 'item_id',
            self::Sightings => 'npc_id',
            self::Accepts => 'quest_id',
        };
    }

    /** The `quest_events.event` the source counts, null for every row. */
    public function event(): ?string
    {
        return $this === self::Accepts ? QuestRecord::ACCEPTED : null;
    }

    /** @return list<self> */
    public static function ofItems(): array
    {
        return [self::LootDrops, self::ItemFlows, self::Crafts];
    }
}
