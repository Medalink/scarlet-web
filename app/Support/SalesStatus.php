<?php

namespace App\Support;

/** Whether a character's sales rows were built (`built`) or cannot be, since a group the rule requires is missing (`blocked`). */
enum SalesStatus: string
{
    case Built = 'built';
    case Blocked = 'blocked';
}
