<?php

use App\Http\Controllers\Web\AtlasController;
use App\Http\Controllers\Web\BountiesController;
use App\Http\Controllers\Web\CompareController;
use Illuminate\Support\Facades\Route;

Route::get('/atlas', AtlasController::class);
Route::get('/bounties', BountiesController::class);
Route::get('/compare', CompareController::class);
