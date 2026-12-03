<?php

namespace App\Actions\Battlenet;

use App\Models\AuctionHouse;
use App\Models\MarketFaction;
use App\Models\RulesetKind;
use App\Support\Battlenet\Client;
use App\Support\Battlenet\Outcome;
use App\Support\Battlenet\Refusals;
use App\Support\Battlenet\Space;

class DiscoverAuctionHouses
{
    public function __construct(private readonly Client $client) {}

    /**
     * Files the houses of the auction index. The index path needs its trailing slash and its ruleset is ignored, so the
     * first ruleset that is out stands in. A house's faction comes from its name; a house whose name names no faction,
     * or an index that is not a list of houses, is logged once a day and skipped.
     *
     * @return int|null how many houses were new, or null when the index could not be read
     */
    public function handle(): ?int
    {
        $result = $this->client->get(Space::Dynamic, '/data/wow/ruleset/'.RulesetKind::Normal->battlenetId().'/auctions/');
        if ($result->outcome !== Outcome::Ok) {
            return null;
        }
        $listed = $result->json['auctions'] ?? null;
        if (! is_array($listed) || ! array_is_list($listed)) {
            Refusals::warn('auction index');

            return null;
        }
        $region = $this->client->region();
        $new = 0;
        foreach ($listed as $house) {
            $id = is_array($house) ? ($house['id'] ?? null) : null;
            $name = is_array($house) ? ($house['name'] ?? null) : null;
            $faction = is_string($name) ? MarketFaction::fromHouseName($name) : null;
            if (! is_int($id) || $id < 1 || $faction === null) {
                Refusals::warn('auction house in the index');

                continue;
            }
            $row = AuctionHouse::query()->firstOrNew(['house_id' => $id]);
            $new += $row->exists ? 0 : 1;
            $row->fill(['region' => $region, 'name' => $name, 'faction' => $faction])->save();
        }

        return $new;
    }
}
