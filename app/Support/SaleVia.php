<?php

namespace App\Support;

/** How a unit was sold, as `character_sales.via` keeps it. */
enum SaleVia: string
{
    case Auction = 'auction';
    case Vendor = 'vendor';
}
