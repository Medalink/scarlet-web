<?php

namespace App\View\Pages;

use App\Actions\Market\ShowMarketCredit;
use App\Models\Market;
use App\View\Dates;
use Illuminate\Support\HtmlString;

/** The credit of a page that shows what the market's prices are worth: the sources the enabled markets come from, AHledger linked as its terms ask and Blizzard as plain text. */
final class MarketCredit
{
    /** `$volumes` is true when the page also shows units sold, which are AHledger's whichever source prices a cell; `$history` when it prices past days, which a switched cell takes from AHledger. */
    public static function line(?string $scannedAt, bool $volumes = true, bool $history = false): HtmlString
    {
        $scans = $scannedAt === null ? '' : ', scans to '.Dates::moment($scannedAt);

        return new HtmlString('Auction prices from '.self::names($volumes, $history)->toHtml().$scans.'. Worth is the market price, or the vendor price when that is higher.');
    }

    /** "AHledger and Blizzard", each source once, in the order AHledger then Blizzard. */
    public static function names(bool $volumes = false, bool $history = false): HtmlString
    {
        $credits = app(ShowMarketCredit::class)->handle($volumes, $history)['credits'];
        $names = array_map(
            fn (string $name): string => $name === Market::CREDIT ? '<a href="'.e(Market::SITE).'" rel="noopener">'.e($name).'</a>' : e($name),
            $credits,
        );

        return new HtmlString(implode(' and ', $names));
    }
}
