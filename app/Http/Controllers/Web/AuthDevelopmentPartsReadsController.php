<?php

namespace App\Http\Controllers\Web;

use App\Actions\Account\CountPartsReads;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/** GET /auth/development/parts-reads: how many scans of `parts` the database has counted. Exists only where the development sign-in does. */
class AuthDevelopmentPartsReadsController extends Controller
{
    public function __invoke(CountPartsReads $count): JsonResponse
    {
        return response()->json(['reads' => $count->handle()]);
    }
}
