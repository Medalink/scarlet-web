<?php

namespace App\Support;

/**
 * The sharing groups the sales rule reads (docs/DESIGN.md, Sales and holdings): `loot` and `economy` are required, the
 * other two refine the result. The order is the one `scarlet-part sales` ranks lines of equal time by.
 */
final class SalesInputs
{
    public const array GROUPS = [SharingGroup::LOOT, SharingGroup::ECONOMY, SharingGroup::IMPORTS, SharingGroup::NAMES];

    public const array REQUIRED = [SharingGroup::LOOT, SharingGroup::ECONOMY];

    /** The tables of one character's sales rows, which a removed input group empties and a removed character takes along. */
    public const array TABLES = ['character_sales', 'character_holdings', 'character_sale_summaries'];
}
