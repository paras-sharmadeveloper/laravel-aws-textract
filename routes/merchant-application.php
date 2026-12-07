<?php

use App\Http\Controllers\MerchantApplication\ApplicationController;
use App\Http\Controllers\MerchantApplication\BusinessSearchController;
use App\Http\Controllers\MerchantApplication\GhlWebhookController;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Merchant application (3 steps)
|--------------------------------------------------------------------------
|
| Step 1 is the form on / and /{affiliate-slug}; it posts here. Every route has
| two or more path segments, so none can clash with an affiliate slug.
|
*/

Route::prefix('apply')->name('apply.')->group(function () {
    Route::get('search/business', BusinessSearchController::class)->middleware('throttle:apply-search')->name('search');
    Route::post('business', [ApplicationController::class, 'store'])->middleware('throttle:apply-submit')->name('store');
    Route::get('link/{token}', [ApplicationController::class, 'link'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:apply-submit')->name('link');

    Route::prefix('{application}')->whereUuid('application')->group(function () {
        Route::get('/', [ApplicationController::class, 'show'])->name('show');
        Route::put('business', [ApplicationController::class, 'update'])->middleware('throttle:apply-submit')->name('update');
        Route::get('status', [ApplicationController::class, 'status'])->middleware('throttle:apply-status')->name('status');
        Route::post('agreement', [ApplicationController::class, 'retryAgreement'])->middleware('throttle:apply-submit')->name('agreement');
        Route::post('later', [ApplicationController::class, 'later'])->middleware('throttle:apply-submit')->name('later');
        Route::post('email-link', [ApplicationController::class, 'emailLink'])->middleware('throttle:apply-submit')->name('email-link');
        Route::post('new-location', [ApplicationController::class, 'newLocation'])->middleware('throttle:apply-uploads')->name('new-location');
        Route::post('presign', [ApplicationController::class, 'presign'])->middleware('throttle:apply-uploads')->name('presign');
        Route::post('files', [ApplicationController::class, 'storeFile'])->middleware('throttle:apply-uploads')->name('files.store');
        Route::delete('files/{file}', [ApplicationController::class, 'destroyFile'])->whereNumber('file')->middleware('throttle:apply-uploads')->name('files.destroy');
        Route::post('submit', [ApplicationController::class, 'submit'])->middleware('throttle:apply-submit')->name('submit');
    });
});

// GHL "Document signed" workflow webhook: server to server, so no CSRF token
Route::post('webhooks/ghl/agreement-signed', GhlWebhookController::class)
    ->withoutMiddleware(ValidateCsrfToken::class)
    ->middleware('throttle:apply-webhook')
    ->name('apply.webhook');
