<?php

namespace App\Support\Discord;

/** How Discord answered a post. */
enum SendOutcome: string
{
    case Sent = 'sent';
    case RateLimited = 'rate-limited';
    case Gone = 'gone';
    case Rejected = 'rejected';
    case Unavailable = 'unavailable';
    case Uncertain = 'uncertain';
    case Throttled = 'throttled';
}
