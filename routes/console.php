<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Affiliate portal ↔ Pipedrive fallback sync (the webhook does it live)
\Illuminate\Support\Facades\Schedule::command('portal:pipedrive-sync')->everyFifteenMinutes()->withoutOverlapping();
\Illuminate\Support\Facades\Schedule::command('portal:check-agreements')->everyFiveMinutes()->withoutOverlapping();
\Illuminate\Support\Facades\Schedule::command('merchant-application:check-agreements')->everyFiveMinutes()->withoutOverlapping();
