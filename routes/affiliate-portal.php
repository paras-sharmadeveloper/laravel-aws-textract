<?php

use App\Http\Controllers\AffiliatePortal;
use App\Http\Middleware\AffiliatePortal\Authenticate;
use App\Http\Middleware\AffiliatePortal\RedirectIfAuthenticated;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| AFFILIATE PORTAL — /portal (affiliates) and /u/{token} (merchant owners)
|--------------------------------------------------------------------------
| Loaded from routes/web.php before the catch-all affiliate links.
*/

// Admin → Affiliates → "Log in as": open an affiliate's portal as them; "Back to admin" ends it
Route::post('admin/affiliates/{affiliate}/impersonate', [AffiliatePortal\Admin\ImpersonateController::class, 'start'])
    ->middleware(['auth', 'can:affiliates.manage'])->name('admin.affiliates.impersonate');
Route::post('portal/impersonate/stop', [AffiliatePortal\Admin\ImpersonateController::class, 'stop'])->name('portal.impersonate.stop');

Route::prefix('portal')->name('portal.')->group(function () {
    Route::middleware(RedirectIfAuthenticated::class)->group(function () {
        Route::get('/login', [AffiliatePortal\AuthController::class, 'showLogin'])->name('login');
        Route::post('/login', [AffiliatePortal\AuthController::class, 'login'])->middleware('throttle:portal-auth')->name('login.attempt');
        Route::get('/forgot-password', [AffiliatePortal\AuthController::class, 'showForgot'])->name('password.request');
        Route::post('/forgot-password', [AffiliatePortal\AuthController::class, 'sendReset'])->middleware('throttle:portal-auth')->name('password.email');
        Route::get('/reset-password/{token}', [AffiliatePortal\AuthController::class, 'showReset'])->name('password.reset');
        Route::post('/reset-password/{token}', [AffiliatePortal\AuthController::class, 'reset'])->middleware('throttle:portal-auth')->name('password.update');
        Route::get('/welcome/{token}', [AffiliatePortal\WelcomeController::class, 'show'])->name('welcome');
        Route::post('/welcome/{token}', [AffiliatePortal\WelcomeController::class, 'store'])->middleware('throttle:portal-auth')->name('welcome.store');
    });

    Route::middleware(Authenticate::class)->group(function () {
        Route::post('/logout', [AffiliatePortal\AuthController::class, 'logout'])->name('logout');

        Route::get('/', [AffiliatePortal\DealController::class, 'index'])->name('deals.index');
        // "Refresh": the affiliate's own deals, leads and applications, 5 times a minute
        Route::post('/refresh', AffiliatePortal\FetchController::class)->name('fetch');
        Route::get('/deals/new', [AffiliatePortal\DealController::class, 'create'])->name('deals.create');
        Route::post('/deals', [AffiliatePortal\DealController::class, 'store'])->middleware('throttle:portal-actions')->name('deals.store');
        Route::get('/deals/{deal}/documents', [AffiliatePortal\DealController::class, 'documents'])->whereNumber('deal')->name('deals.documents');
        Route::post('/deals/{deal}/documents', [AffiliatePortal\DealController::class, 'chooseMethod'])->whereNumber('deal')->middleware('throttle:portal-actions')->name('deals.method');
        Route::post('/deals/{deal}/resend-link', [AffiliatePortal\DealController::class, 'resendLink'])->whereNumber('deal')->middleware('throttle:portal-actions')->name('deals.resend');
        Route::post('/deals/{deal}/agreement', [AffiliatePortal\AgreementController::class, 'deal'])->whereNumber('deal')->middleware('throttle:portal-actions')->name('deals.agreement');
        Route::get('/deals/{deal}/upload', [AffiliatePortal\DealController::class, 'upload'])->whereNumber('deal')->name('deals.upload');
        Route::put('/deals/{deal}/new-location', [AffiliatePortal\DealController::class, 'setNewLocation'])->whereNumber('deal')->name('deals.new-location');
        Route::post('/deals/{deal}/files', [AffiliatePortal\DealController::class, 'storeFile'])->whereNumber('deal')->middleware('throttle:portal-uploads')->name('deals.files.store');
        Route::delete('/deals/{deal}/files/{document}', [AffiliatePortal\DealController::class, 'destroyFile'])->whereNumber(['deal', 'document'])->name('deals.files.destroy');
        Route::post('/deals/{deal}/submit', [AffiliatePortal\DealController::class, 'submitDocuments'])->whereNumber('deal')->name('deals.submit');

        Route::get('/places', [AffiliatePortal\PlacesController::class, 'search'])->middleware('throttle:portal-search')->name('places.search');

        Route::get('/profile', [AffiliatePortal\ProfileController::class, 'show'])->name('profile');
        Route::put('/profile/contact', [AffiliatePortal\ProfileController::class, 'updateContact'])->name('profile.contact');
        Route::post('/profile/email', [AffiliatePortal\ProfileController::class, 'requestEmailChange'])->middleware('throttle:portal-auth')->name('profile.email');
        Route::get('/profile/email/{account}/confirm', [AffiliatePortal\ProfileController::class, 'confirmEmail'])->middleware('signed')->name('profile.email.confirm');
        Route::put('/profile/password', [AffiliatePortal\ProfileController::class, 'updatePassword'])->middleware('throttle:portal-auth')->name('profile.password');
        Route::put('/profile/business', [AffiliatePortal\ProfileController::class, 'updateBusiness'])->name('profile.business');
        Route::put('/profile/notifications', [AffiliatePortal\ProfileController::class, 'updateNotifications'])->name('profile.notifications');

        Route::get('/commissions', [AffiliatePortal\CommissionController::class, 'index'])->name('commissions');
        Route::get('/commissions/export', [AffiliatePortal\CommissionController::class, 'export'])->name('commissions.export');

        Route::get('/notifications', [AffiliatePortal\NotificationController::class, 'index'])->name('notifications');
        Route::post('/notifications/read-all', [AffiliatePortal\NotificationController::class, 'markAllRead'])->name('notifications.read-all');
        Route::post('/notifications/{notification}/read', [AffiliatePortal\NotificationController::class, 'markRead'])->whereNumber('notification')->name('notifications.read');
        Route::delete('/notifications/{notification}', [AffiliatePortal\NotificationController::class, 'destroy'])->whereNumber('notification')->name('notifications.destroy');

        Route::get('/book-a-call', [AffiliatePortal\CallController::class, 'show'])->name('calls.show');
        Route::post('/book-a-call', [AffiliatePortal\CallController::class, 'store'])->middleware('throttle:portal-actions')->name('calls.store');

        Route::get('/resources', [AffiliatePortal\ResourceController::class, 'index'])->name('resources');
        Route::get('/resources/{resource}', [AffiliatePortal\ResourceFileController::class, 'show'])->whereNumber('resource')->name('resources.show');
        Route::get('/resources/{resource}/file', [AffiliatePortal\ResourceFileController::class, 'file'])->whereNumber('resource')->name('resources.file');

        Route::get('/support', [AffiliatePortal\SupportController::class, 'show'])->name('support');
        Route::post('/support', [AffiliatePortal\SupportController::class, 'store'])->middleware('throttle:portal-actions')->name('support.store');
    });
});

// Merchant owner's secure upload link
Route::prefix('u')->name('portal.owner.')->middleware('throttle:portal-uploads')->group(function () {
    Route::get('/{token}', [AffiliatePortal\OwnerUploadController::class, 'show'])->where('token', '[A-Za-z0-9]{40}')->name('show');
    Route::post('/{token}/files', [AffiliatePortal\OwnerUploadController::class, 'store'])->where('token', '[A-Za-z0-9]{40}')->name('files.store');
    Route::delete('/{token}/files/{document}', [AffiliatePortal\OwnerFileController::class, 'destroy'])->where(['token' => '[A-Za-z0-9]{40}', 'document' => '[0-9]+'])->name('files.destroy');
    Route::post('/{token}/submit', [AffiliatePortal\OwnerUploadController::class, 'submit'])->where('token', '[A-Za-z0-9]{40}')->name('submit');
});

// Admin → Resources: what every affiliate sees on the portal's Resources screen
Route::prefix('admin/resources')->name('admin.resources.')->middleware(['auth', 'can:affiliates.manage'])->group(function () {
    Route::get('/', [AffiliatePortal\Admin\ResourceController::class, 'index'])->name('index');
    Route::post('/', [AffiliatePortal\Admin\ResourceController::class, 'store'])->name('store');
    Route::get('/{resource}/edit', [AffiliatePortal\Admin\ResourceController::class, 'edit'])->whereNumber('resource')->name('edit');
    Route::put('/{resource}', [AffiliatePortal\Admin\ResourceController::class, 'update'])->whereNumber('resource')->name('update');
    Route::delete('/{resource}', [AffiliatePortal\Admin\ResourceController::class, 'destroy'])->whereNumber('resource')->name('destroy');
    Route::get('/{resource}/file', [AffiliatePortal\Admin\ResourceController::class, 'file'])->whereNumber('resource')->name('file');
});

// Admin → Pipedrive sync: "Fetch all leads" and the deals still missing from boards
Route::prefix('admin/pipedrive-sync')->name('admin.pipedrive-sync.')->middleware(['auth', 'can:affiliates.manage'])->group(function () {
    Route::get('/', [AffiliatePortal\Admin\PipedriveSyncController::class, 'index'])->name('index');
    Route::post('/fetch', [AffiliatePortal\Admin\PipedriveSyncController::class, 'fetch'])->name('fetch');
});

// Pipedrive deal webhook: server to server, basic auth, no CSRF token
Route::post('webhooks/pipedrive/deals', AffiliatePortal\PipedriveWebhookController::class)
    ->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
    ->middleware('throttle:240,1')
    ->name('portal.webhooks.pipedrive');
