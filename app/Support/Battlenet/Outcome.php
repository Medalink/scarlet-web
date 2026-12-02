<?php

namespace App\Support\Battlenet;

/** How one request to the API ended. */
enum Outcome: string
{
    /** 200 with a JSON object. */
    case Ok = 'ok';

    /** 304: the stored copy is still the answer. */
    case NotModified = 'not modified';

    /** 404: the API holds nothing under that path. */
    case Missing = 'missing';

    /** 429, a server error, a connection failure or a request paused behind one: nothing was learned, try again later. */
    case Transient = 'transient';

    /** The API refused the credentials or the request, or answered a body that is not a JSON object. */
    case Refused = 'refused';
}
