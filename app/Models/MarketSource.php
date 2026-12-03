<?php

namespace App\Models;

/**
 * Who a market's prices come from. A cell (ruleset, faction, region) has at most one active market, so a price is
 * never a mix of two sources (docs/DESIGN.md, Imported market prices).
 */
enum MarketSource: string
{
    case Ahledger = 'ahledger';
    case Battlenet = 'battlenet';

    /** The name a credit line carries. */
    public function credit(): string
    {
        return match ($this) {
            self::Ahledger => Market::CREDIT,
            self::Battlenet => Market::CREDIT_BLIZZARD,
        };
    }

    /** The prefix of the ids of this source's markets: `forever.pvp.horde.us` for AHledger, `bnet.pvp.horde.us` for Blizzard. */
    public function idPrefix(): string
    {
        return match ($this) {
            self::Ahledger => Market::GAME,
            self::Battlenet => Market::ID_BATTLENET,
        };
    }
}
