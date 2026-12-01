<?php

namespace App\Contracts;

use App\Support\Atlas\AtlasCursor;
use App\Support\Atlas\AtlasPage;

/** The read of one table of `/atlas`: a page of its rows after the cursor. */
interface AtlasReader
{
    public function handle(?AtlasCursor $cursor): AtlasPage;
}
