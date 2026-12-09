<?php

namespace App\Http\Controllers\AffiliatePortal\Admin;

use App\Http\Controllers\Controller;
use App\Models\Affiliate;
use App\Models\AffiliatePortal\PortalAccount;
use App\Providers\AffiliatePortalServiceProvider;
use App\Support\AffiliatePortal\Impersonation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * Admin → Affiliates → "Log in as": opens the affiliate's portal as them, without their password.
 * The admin stays signed in to the admin side, and a bar on every portal page leads back.
 */
class ImpersonateController extends Controller
{
    public function start(Request $request, Affiliate $affiliate)
    {
        $account = PortalAccount::where('affiliate_id', $affiliate->id)->first();

        if (!$account) {
            return back()->with('error', "{$affiliate->name} has no portal login yet. Edit the affiliate and send a welcome link first.");
        }

        if (!$account->canSignIn()) {
            return back()->with('error', "{$affiliate->name} is disabled. Enable the affiliate to open their portal.");
        }

        $admin = $request->user();
        Auth::guard(AffiliatePortalServiceProvider::GUARD)->login($account);
        $request->session()->put(Impersonation::SESSION_KEY, ['id' => $admin->id, 'name' => $admin->name]);

        Log::info('Admin opened an affiliate portal', ['admin_id' => $admin->id, 'affiliate_id' => $affiliate->id]);

        return redirect()->route('portal.deals.index');
    }

    /** Leave the affiliate's portal and go back to Admin → Affiliates. */
    public function stop(Request $request)
    {
        if (Impersonation::active()) {
            Auth::guard(AffiliatePortalServiceProvider::GUARD)->logout();
            Impersonation::forget();
            $request->session()->regenerateToken();
        }

        return redirect()->route('admin.affiliates.index');
    }
}
