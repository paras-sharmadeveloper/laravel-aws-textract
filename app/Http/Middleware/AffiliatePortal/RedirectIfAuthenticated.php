<?php

namespace App\Http\Middleware\AffiliatePortal;

use App\Providers\AffiliatePortalServiceProvider;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class RedirectIfAuthenticated
{
    public function handle(Request $request, Closure $next)
    {
        if (Auth::guard(AffiliatePortalServiceProvider::GUARD)->user()?->canSignIn()) {
            return redirect()->route('portal.deals.index');
        }

        return $next($request);
    }
}
