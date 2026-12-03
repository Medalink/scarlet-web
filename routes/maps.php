<?php

use App\Http\Controllers\Web\DungeonMapController;
use App\Http\Controllers\Web\MapTileController;
use App\Http\Controllers\Web\RenderController;
use App\Http\Controllers\Web\SceneArtController;
use App\Support\Battlenet\Render;
use Illuminate\Support\Facades\Route;

Route::get('/map-tiles/manifest.json', [MapTileController::class, 'manifest'])->name('map-tiles.manifest');

Route::get('/map-tiles/detail/manifest.json', [MapTileController::class, 'detailManifest'])->name('map-tiles.detail-manifest');

Route::get('/map-tiles/detail/{file}', [MapTileController::class, 'detail'])
    ->where('file', '[0-9]{1,6}\.[0-9a-f]{16}\.bin')
    ->name('map-tiles.detail');

Route::get('/map-tiles/{version}/{look}/{z}/{x}/{y}.webp', [MapTileController::class, 'tile'])
    ->where(['version' => '[0-9a-f]{10}', 'z' => '[0-9]{1,2}', 'x' => '[0-9]{1,4}', 'y' => '[0-9]{1,4}'])
    ->name('map-tiles.tile');

Route::get('/dungeon-maps/{instance}/{floor}.webp', [DungeonMapController::class, 'floor'])
    ->where(['instance' => '[0-9]{1,6}', 'floor' => '[0-9]{1,2}'])
    ->name('dungeon-maps.floor');

Route::get('/scene-art/{scene}/models.json', [SceneArtController::class, 'models'])->name('scene-art.models');
Route::get('/scene-art/{scene}/tex/{id}.png', [SceneArtController::class, 'texture'])->where('id', '[0-9]{1,10}')->name('scene-art.texture');
Route::get('/scene-art/{scene}/icons/{id}.png', [SceneArtController::class, 'icon'])->where('id', '[0-9]{1,10}')->name('scene-art.icon');
Route::get('/item-icons/{id}.png', [SceneArtController::class, 'itemIcon'])->where('id', '[0-9]{1,10}')->name('item-icons.icon');
Route::get('/item-icons/item/{itemId}.png', [SceneArtController::class, 'itemIconByItem'])->where('itemId', '[0-9]{1,7}')->name('item-icons.item');
Route::get('/spell-icons/{id}.png', [SceneArtController::class, 'spellIcon'])->where('id', '[0-9]{1,10}')->name('spell-icons.icon');

Route::get('/game-art/renders/{file}', [RenderController::class, 'show'])
    ->where('file', Render::FILE)
    ->name('game-art.render');
Route::get('/game-art/icons/{file}.{extension}', [RenderController::class, 'icon'])
    ->where(['file' => '[0-9]{1,10}', 'extension' => 'png|jpg'])
    ->name('game-art.icon');
