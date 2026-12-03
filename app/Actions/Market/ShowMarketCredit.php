<?php

namespace App\Actions\Market;

use App\Models\Market;
use App\Models\MarketSource;

class ShowMarketCredit
{
    /**
     * Who an answer that prices items from the enabled markets credits (docs/DESIGN.md, Auctions): the sources of the
     * markets readers use, AHledger first. An answer that also shows units sold passes `$volumes`, since those figures
     * come from AHledger's pulled markets whichever source prices the cell. An answer that prices past days passes
     * `$history`, since a cell that switched to Blizzard still takes its older days from AHledger's scanned market
     * (`App\Support\MarketHistory`). `credit` is AHledger's name and link, the object its terms ask for, or null when it
     * is not a source; `credits` names every source used. With no enabled market, as before any price is imported,
     * AHledger stands as the source.
     *
     * @return array{credit: array{name: string, url: string}|null, credits: list<string>}
     */
    public function handle(bool $volumes = false, bool $history = false): array
    {
        $used = Market::query()
            ->where(fn ($query) => $query->where('enabled', true)
                ->when($volumes, fn ($or) => $or->orWhere(
                    fn ($sold) => $sold->where('source', MarketSource::Ahledger->value)->where('pulled', true),
                ))
                ->when($history, fn ($or) => $or->orWhere(
                    fn ($past) => $past->where('source', MarketSource::Ahledger->value)->whereNotNull('scanned_at'),
                )))
            ->distinct()->pluck('source')->all();
        $sources = array_values(array_filter(MarketSource::cases(), fn (MarketSource $source): bool => in_array($source, $used, true)));
        $sources = $sources === [] ? [MarketSource::Ahledger] : $sources;

        return [
            'credit' => in_array(MarketSource::Ahledger, $sources, true) ? ['name' => Market::CREDIT, 'url' => Market::SITE] : null,
            'credits' => array_map(fn (MarketSource $source): string => $source->credit(), $sources),
        ];
    }
}
