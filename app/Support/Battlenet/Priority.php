<?php

namespace App\Support\Battlenet;

/** The order a due character is read in: the first class is read first, the longest waiting first within each. */
enum Priority
{
    /** A name claimed by a player and not hidden. */
    case Claimed;

    /** A character an install uploaded. */
    case Uploader;

    /** A name in a guild that has an Uploader member. */
    case Guildmate;

    /** Any other name. */
    case Other;
}
