<?php

namespace App\Providers;

use App\Models\AffiliatePortal\PortalAccount;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * Registers the affiliate portal's own "affiliate" auth guard, separate from the
 * admin "web" guard, so config/auth.php stays untouched.
 */
class AffiliatePortalServiceProvider extends ServiceProvider
{
    public const GUARD = 'affiliate';

    public function register(): void
    {
        config([
            'auth.guards.' . self::GUARD => ['driver' => 'session', 'provider' => 'portal_accounts'],
            'auth.providers.portal_accounts' => ['driver' => 'eloquent', 'model' => PortalAccount::class],
        ]);
    }

    /**
     * Named rate limits, each with its own counter per route and person.
     */
    public function boot(): void
    {
        $key = fn(Request $r) => implode('|', [$r->route()?->getName(), $r->user(self::GUARD)?->getAuthIdentifier() ?: $r->ip(), $r->route('token')]);

        RateLimiter::for('portal-auth', fn(Request $r) => Limit::perMinute(5)->by('portal-auth|' . $key($r)));
        RateLimiter::for('portal-actions', fn(Request $r) => Limit::perMinute(20)->by('portal-actions|' . $key($r)));
        RateLimiter::for('portal-uploads', fn(Request $r) => Limit::perMinute(120)->by('portal-uploads|' . $key($r)));
        RateLimiter::for('portal-search', fn(Request $r) => Limit::perMinute(60)->by('portal-search|' . $key($r)));
    }
}
