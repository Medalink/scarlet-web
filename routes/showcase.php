<?php

use App\Http\Controllers\Web\AtlasController;
use App\Http\Controllers\Web\CompareController;
use Illuminate\Support\Facades\Route;

Route::get('/atlas', AtlasController::class);
Route::get('/compare', CompareController::class);
