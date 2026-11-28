<?php

namespace App\Support;

/** The decoder's `skill_listings.kind`: the name and category of a skill line, or a header row of the skills list (docs/ROWS.md). */
enum SkillListingKind: string
{
    case Name = 'KN';
    case Header = 'SV';
}
