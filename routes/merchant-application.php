<?php

use App\Http\Controllers\MerchantApplication\AdminApplicationController;
use App\Http\Controllers\MerchantApplication\ApplicationController;
use App\Http\Controllers\MerchantApplication\PortalApplicationController;
use App\Http\Middleware\AffiliatePortal\Authenticate as PortalAuthenticate;
use App\Http\Controllers\MerchantApplication\BusinessSearchController;
use App\Http\Controllers\MerchantApplication\GhlWebhookController;
use App\Http\Controllers\MerchantApplication\PandaDocWebhookController;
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
    Route::get('check/business', \App\Http\Controllers\MerchantApplication\BusinessCheckController::class)->middleware('throttle:apply-search')->name('check');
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

// PandaDoc "Document state changed" webhook: signed with the shared key, no CSRF token
Route::post('webhooks/pandadoc', PandaDocWebhookController::class)
    ->withoutMiddleware(ValidateCsrfToken::class)
    ->middleware('throttle:apply-webhook')
    ->name('apply.pandadoc-webhook');

// Admin portal: applications, behind the existing leads permissions
Route::prefix('admin/applications')->name('admin.applications.')->middleware('auth')->group(function () {
    Route::middleware('can:leads.view')->group(function () {
        Route::get('/', [AdminApplicationController::class, 'index'])->name('index');
        Route::get('{application}', [AdminApplicationController::class, 'show'])->whereUuid('application')->name('show');
        Route::get('{application}/files/{file}', [AdminApplicationController::class, 'file'])->whereUuid('application')->whereNumber('file')->name('file');
    });

    Route::middleware('can:leads.retry')->prefix('{application}')->whereUuid('application')->group(function () {
        Route::post('send-link', [AdminApplicationController::class, 'sendLink'])->name('send-link');
        Route::post('files', [AdminApplicationController::class, 'upload'])->name('upload');
        Route::delete('files/{file}', [AdminApplicationController::class, 'destroyFile'])->whereNumber('file')->name('files.destroy');
        Route::post('new-location', [AdminApplicationController::class, 'newLocation'])->name('new-location');
        Route::post('submit', [AdminApplicationController::class, 'submit'])->name('submit');
    });
});

// Affiliate portal: applications from the affiliate's link, and uploading for the merchant
Route::prefix('portal/applications')->name('portal.applications.')->middleware(PortalAuthenticate::class)->group(function () {
    Route::get('/', [PortalApplicationController::class, 'index'])->name('index');

    Route::prefix('{application}')->whereUuid('application')->group(function () {
        Route::post('resend-agreement', [\App\Http\Controllers\AffiliatePortal\AgreementController::class, 'application'])->middleware('throttle:apply-submit')->name('resend-agreement');
        Route::get('documents', [PortalApplicationController::class, 'documents'])->name('documents');
        Route::post('new-location', [PortalApplicationController::class, 'newLocation'])->middleware('throttle:apply-uploads')->name('new-location');
        Route::post('presign', [PortalApplicationController::class, 'presign'])->middleware('throttle:apply-uploads')->name('presign');
        Route::post('files', [PortalApplicationController::class, 'storeFile'])->middleware('throttle:apply-uploads')->name('files.store');
        Route::delete('files/{file}', [PortalApplicationController::class, 'destroyFile'])->whereNumber('file')->middleware('throttle:apply-uploads')->name('files.destroy');
        Route::post('send-link', [PortalApplicationController::class, 'sendLink'])->middleware('throttle:apply-submit')->name('send-link');
        Route::post('submit', [PortalApplicationController::class, 'submit'])->middleware('throttle:apply-submit')->name('submit');
    });
});
