<?php

use App\Http\Controllers\Web\CardController;
use App\Support\Card\CardKind;
use Illuminate\Support\Facades\Route;

Route::get('/cards/{kind}/{key}.png', CardController::class)->where(['kind' => implode('|', CardKind::values()), 'key' => '[^/]+']);
