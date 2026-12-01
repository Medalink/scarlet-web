<?php

namespace App\View\Pages;

use App\Models\Market;
use App\View\Dates;
use Illuminate\Support\HtmlString;

/** The credit line of a page that shows what the market's prices are worth. */
final class MarketCredit
{
    public static function line(?string $scannedAt): HtmlString
    {
        $site = '<a href="'.e(Market::SITE).'" rel="noopener">'.e(Market::CREDIT).'</a>';
        $scans = $scannedAt === null ? '' : ', scans to '.Dates::moment($scannedAt);

        return new HtmlString('Auction prices from '.$site.$scans.'. Worth is the market price, or the vendor price when that is higher.');
    }
}
