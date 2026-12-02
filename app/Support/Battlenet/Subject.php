<?php

namespace App\Support\Battlenet;

/** Why the site reads a character's profile; the higher tier is read first and keeps more sections. */
enum Subject: int
{
    /** A player in a recent combat log who has no character here. */
    case Logged = 2;

    /** A character an install uploaded. */
    case Uploader = 3;

    /** The tier of a character that is both: the higher one. */
    public function orHigher(self $other): self
    {
        return $this->value >= $other->value ? $this : $other;
    }
}
