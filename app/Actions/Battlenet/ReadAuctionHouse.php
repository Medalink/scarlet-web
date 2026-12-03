<?php

namespace App\Actions\Battlenet;

use App\Models\RulesetKind;
use App\Support\Battlenet\AuctionBook;
use App\Support\Battlenet\Client;
use App\Support\Battlenet\HouseRead;
use App\Support\Battlenet\Outcome;
use App\Support\Battlenet\Refusals;
use App\Support\Battlenet\Result;
use App\Support\Battlenet\Space;
use Carbon\CarbonImmutable;

class ReadAuctionHouse
{
    public function __construct(private readonly Client $client, private readonly ReadAuctionBody $read) {}

    /**
     * One house's listings: its item auctions, then its commodities, folded into one book. The API ignores the
     * ruleset in the path, so the first ruleset that is out stands in for it. With `$ifModifiedSince` an unchanged item
     * body ends the read as `NotModified` before the commodities are asked for; a house with no commodities page is
     * read without it. A read that runs out of time before `$deadline` (a Unix time) is `Transient`. A body the code
     * cannot read is refused and logged once a day.
     */
    public function handle(int $houseId, ?string $ifModifiedSince = null, ?float $deadline = null): HouseRead
    {
        $path = '/data/wow/ruleset/'.RulesetKind::Normal->battlenetId().'/auctions/'.$houseId;
        $items = (string) tempnam((string) config('scarlet.work_dir'), 'house');
        $commodities = (string) tempnam((string) config('scarlet.work_dir'), 'house');

        try {
            $first = $this->client->stream(Space::Dynamic, $path, $items, $ifModifiedSince, $deadline);
            if ($first->outcome !== Outcome::Ok) {
                return HouseRead::of($first->outcome, $first->retryAfter);
            }
            $book = new AuctionBook;
            if (! $this->read->handle($items, false, $book)) {
                return $this->refused();
            }
            $second = $this->client->stream(Space::Dynamic, $path.'/commodities', $commodities, null, $deadline);
            if ($second->outcome === Outcome::Ok && ! $this->read->handle($commodities, true, $book)) {
                return $this->refused();
            }
            if (! in_array($second->outcome, [Outcome::Ok, Outcome::Missing], true)) {
                return HouseRead::of($second->outcome === Outcome::Refused ? Outcome::Refused : Outcome::Transient, $second->retryAfter);
            }

            return new HouseRead(Outcome::Ok, $book, $this->modifiedAt($first));
        } finally {
            @unlink($items);
            @unlink($commodities);
        }
    }

    private function refused(): HouseRead
    {
        Refusals::warn('auction house');

        return HouseRead::of(Outcome::Refused);
    }

    private function modifiedAt(Result $result): CarbonImmutable
    {
        $time = $result->lastModified === null ? false : strtotime($result->lastModified);

        return $time === false ? CarbonImmutable::now() : CarbonImmutable::createFromTimestampUTC($time);
    }
}
