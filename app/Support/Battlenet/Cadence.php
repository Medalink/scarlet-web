<?php

namespace App\Support\Battlenet;

/** How often a section is read: on every read that finds a new login, or at most once a week. */
enum Cadence
{
    case Login;
    case Weekly;
}
