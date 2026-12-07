<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * Rate limits for the 3-step merchant application, each with its own counter
 * per route, visitor and application.
 */
class MerchantApplicationServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $key = fn(Request $r) => implode('|', [$r->route()?->getName(), $r->ip(), $r->route('application')?->public_id ?? $r->route('application')]);

        RateLimiter::for('apply-search', fn(Request $r) => Limit::perMinute(40)->by('apply-search|' . $r->ip()));
        RateLimiter::for('apply-submit', fn(Request $r) => Limit::perMinute(10)->by('apply-submit|' . $key($r)));
        RateLimiter::for('apply-status', fn(Request $r) => Limit::perMinute(30)->by('apply-status|' . $key($r)));
        RateLimiter::for('apply-uploads', fn(Request $r) => Limit::perMinute(120)->by('apply-uploads|' . $key($r)));
        RateLimiter::for('apply-webhook', fn(Request $r) => Limit::perMinute(120)->by('apply-webhook|' . $r->ip()));
    }
}
