<?php

namespace App\Http\Middleware\AffiliatePortal;

use App\Providers\AffiliatePortalServiceProvider;
use App\Support\AffiliatePortal\Impersonation;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Only signed-in affiliates whose link is still active get into the portal.
 */
class Authenticate
{
    public function handle(Request $request, Closure $next)
    {
        $guard = Auth::guard(AffiliatePortalServiceProvider::GUARD);
        $account = $guard->user();

        // An admin viewing as the affiliate who has since signed out of the admin side: end it
        if ($account && Impersonation::active() && !Impersonation::adminStillSignedIn()) {
            $guard->logout();
            Impersonation::forget();

            return redirect()->route('portal.login');
        }

        if ($account && !$account->canSignIn()) {
            $guard->logout();
            $request->session()->regenerateToken();

            return redirect()->route('portal.login')->with('error', 'Your affiliate account is disabled. Contact DPS Payments for help.');
        }

        if (!$account) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Your session has ended. Please sign in again.'], 401);
            }

            return redirect()->guest(route('portal.login'));
        }

        // Make the affiliate guard the default for this request, so $request->user() is the portal account
        Auth::shouldUse(AffiliatePortalServiceProvider::GUARD);

        return $next($request);
    }
}
