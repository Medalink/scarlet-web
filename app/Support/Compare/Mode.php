<?php

namespace App\Support\Compare;

/** What the two sides of a comparison are. */
enum Mode: string
{
    case Characters = 'characters';
    case Classes = 'classes';
}
