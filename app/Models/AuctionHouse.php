<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One of Blizzard's auction houses (docs/DESIGN.md, Auctions). A house serves prices only once it is mapped to a market
 * cell (`ruleset` set): the API's ruleset in the URL is ignored, so a house says nothing about its own ruleset and the
 * fingerprint against AHledger's cells (`MapAuctionHouses`) or a hand-written row decides it. `faction` comes from the
 * house's name.
 *
 * @property int $house_id
 * @property string $region
 * @property string $name
 * @property MarketFaction $faction
 * @property string|null $ruleset
 * @property int|null $score
 * @property HouseMapping|null $mapped_by
 * @property Carbon|null $mapped_at
 * @property Carbon|null $modified_at
 * @property Carbon|null $scanned_at
 * @property Carbon|null $match_failed_at when `MapAuctionHouses` last read the house and left it unmapped
 */
class AuctionHouse extends Model
{
    protected $table = 'bnet_auction_houses';

    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = 'house_id';

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'faction' => MarketFaction::class,
            'mapped_by' => HouseMapping::class,
            'mapped_at' => 'datetime',
            'modified_at' => 'datetime',
            'scanned_at' => 'datetime',
            'match_failed_at' => 'datetime',
        ];
    }
}
