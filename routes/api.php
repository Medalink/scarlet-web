<?php

use App\Http\Controllers\Api\V1\Upload\InstallArmoryController;
use App\Http\Controllers\Api\V1\Upload\InstallClassPageController;
use App\Http\Controllers\Api\V1\Upload\InstallController;
use App\Http\Controllers\Api\V1\Upload\InstallFeatController;
use App\Http\Controllers\Api\V1\Upload\InstallIntelController;
use App\Http\Controllers\Api\V1\Upload\InstallItemValueController;
use App\Http\Controllers\Api\V1\Upload\InstallLevellingController;
use App\Http\Controllers\Api\V1\Upload\UploadController;
use App\Http\Middleware\PublicApi;
use App\Http\Middleware\RateLimitRequests;
use App\Http\Middleware\RecordApiCall;
use App\Http\Middleware\RedirectRenamedCharacter;
use App\Http\Requests\Upload\ClassPageRequest;
use App\Models\ApiSurface;
use App\Support\PublicApiCatalog;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/public')->middleware([RecordApiCall::class.':'.ApiSurface::Public->value, PublicApi::class])->group(function (): void {
    foreach (PublicApiCatalog::endpoints() as $endpoint) {
        $route = Route::get($endpoint['path'], $endpoint['action'])->where($endpoint['where'])->name(PublicApiCatalog::ROUTE_PREFIX.$endpoint['name']);
        if (str_starts_with($endpoint['path'], '/characters/{name}')) {
            $route->middleware(RedirectRenamedCharacter::class);
        }
    }
});

// The upload API, versioned by path (docs/API.md). Everything but registration is signed by an install.
Route::prefix('v1')->middleware(RecordApiCall::class.':'.ApiSurface::Upload->value)->group(function (): void {
    Route::post('installs', [InstallController::class, 'store'])
        ->middleware('scarlet.rate:'.RateLimitRequests::REGISTRATION);

    Route::middleware(['scarlet.rate:'.RateLimitRequests::IP, 'scarlet.signed', 'scarlet.rate:'.RateLimitRequests::INSTALL])->group(function (): void {
        Route::get('installs/me', [InstallController::class, 'show']);
        Route::delete('installs/me/link', [InstallController::class, 'unlink']);
        Route::post('installs/link-code', [InstallController::class, 'linkCode']);
        Route::get('installs/me/feats', [InstallFeatController::class, 'show']);
        Route::post('installs/me/feats/seen', [InstallFeatController::class, 'seen']);
        Route::get('installs/me/item-values', [InstallItemValueController::class, 'index']);
        Route::get('installs/me/item-values/days', [InstallItemValueController::class, 'range']);
        Route::get('installs/me/item-values/{item}/days', [InstallItemValueController::class, 'days']);
        Route::get('installs/me/market', [InstallIntelController::class, 'market']);
        Route::get('installs/me/world', [InstallIntelController::class, 'world']);
        Route::get('installs/me/armory', [InstallArmoryController::class, 'show']);
        Route::get('installs/me/class-page/{character?}', [InstallClassPageController::class, 'show'])->where('character', ClassPageRequest::NAME_PATTERN);
        Route::get('installs/me/levelling/{character}', [InstallLevellingController::class, 'show'])->where('character', ClassPageRequest::NAME_PATTERN);

        Route::prefix('upload')->group(function (): void {
            Route::post('sync', [UploadController::class, 'sync']);
            Route::post('manifest', [UploadController::class, 'manifest']);
            Route::post('parts', [UploadController::class, 'parts']);
            Route::get('status', [UploadController::class, 'status']);
            Route::put('groups/{key}', [UploadController::class, 'restoreGroup'])->where('key', '[a-z]{2,16}');
            Route::delete('groups/{key}', [UploadController::class, 'removeGroup'])->where('key', '[a-z]{2,16}');
            Route::delete('characters/{character}', [UploadController::class, 'removeCharacter'])->where('character', ClassPageRequest::NAME_PATTERN);
            Route::delete('/', [UploadController::class, 'removeEverything']);
        });
    });
});
