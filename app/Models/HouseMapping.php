<?php

namespace App\Models;

/** How an auction house came to be mapped to a market cell. */
enum HouseMapping: string
{
    case Fingerprint = 'fingerprint';
    case Manual = 'manual';
}
