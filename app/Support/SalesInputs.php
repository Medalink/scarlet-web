<?php

namespace App\Support;

/**
 * The sharing groups the sales rule reads (docs/DESIGN.md, Sales and holdings): `loot`, `economy` and `names` are
 * required, `imports` refines the result. The order is the one `scarlet-part sales` ranks lines of equal time by.
 */
final class SalesInputs
{
    public const array GROUPS = [SharingGroup::LOOT, SharingGroup::ECONOMY, SharingGroup::IMPORTS, SharingGroup::NAMES];

    public const array REQUIRED = [SharingGroup::LOOT, SharingGroup::ECONOMY, SharingGroup::NAMES];

    /** The tables of one character's sales rows, which a removed input group empties and a removed character takes along. */
    public const array TABLES = ['character_sales', 'character_holdings', 'character_sale_summaries'];

    /** Where a rebuild writes its sale and holding rows before swapping them in; they go wherever `TABLES` rows go. */
    public const array STAGING = ['character_sales_staging', 'character_holdings_staging'];
}
