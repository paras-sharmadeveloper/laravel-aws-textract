<?php

namespace App\Http\Controllers\AffiliatePortal\Admin;

use App\Http\Controllers\Controller;
use App\Models\Affiliate;
use App\Models\AffiliatePortal\PortalAccount;
use App\Providers\AffiliatePortalServiceProvider;
use App\Support\AffiliatePortal\Impersonation;
use App\Support\AffiliatePortal\PortalInvite;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Admin → Affiliates → "Log in as": opens the affiliate's portal as them, without their password.
 * The admin stays signed in to the admin side, and a bar on every portal page leads back.
 */
class ImpersonateController extends Controller
{
    public function start(Request $request, Affiliate $affiliate)
    {
        $account = PortalAccount::where('affiliate_id', $affiliate->id)->first();

        // No login yet: the admin confirmed in the popup, so create one (username = their email)
        if (!$account && $request->boolean('create')) {
            $account = $this->createLogin($affiliate);

            if (is_string($account)) {
                return back()->with('error', $account);
            }
        }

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

    /**
     * A portal login for an affiliate who has none: the email is the username and the password is
     * random (nobody knows it). The affiliate gets the welcome email to choose their own password.
     * Returns the account, or the reason it can't be made.
     */
    private function createLogin(Affiliate $affiliate): PortalAccount|string
    {
        $username = PortalAccount::normalizeUsername($affiliate->email);

        if ($username === '') {
            return "{$affiliate->name} has no email. Add their email first; it becomes their portal username.";
        }

        if (PortalAccount::where('username', $username)->exists()) {
            return "{$affiliate->email} is already the portal login of another affiliate.";
        }

        $account = PortalAccount::create(['affiliate_id' => $affiliate->id, 'username' => $username, 'password' => Str::random(40)]);
        Log::info('Admin created a portal login to open it', ['admin_id' => auth()->id(), 'affiliate_id' => $affiliate->id]);

        // Same welcome email as Create affiliate; a mail failure never stops the admin opening the portal
        try {
            PortalInvite::send($account);
        } catch (\Throwable $e) {
            report($e);
        }

        return $account;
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
