<?php

namespace App\Http\Controllers\AffiliatePortal;

use App\Http\Controllers\Controller;
use App\Models\AffiliatePortal\PortalAccount;
use App\Providers\AffiliatePortalServiceProvider;
use App\Support\AffiliatePortal\PortalMailer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    private const RESET_MINUTES = 60;

    public function showLogin()
    {
        return view('affiliate-portal.auth.login');
    }

    public function login(Request $request)
    {
        $data = $request->validate([
            'login' => 'required|string|max:255',
            'password' => 'required|string|max:255',
        ], [], ['login' => 'email or username']);

        $account = PortalAccount::findForLogin($data['login']);

        if (!$account || !Hash::check($data['password'], $account->password)) {
            return back()->withInput($request->only('login'))->with('error', 'These details do not match an affiliate account.');
        }

        if (!$account->canSignIn()) {
            return back()->withInput($request->only('login'))->with('error', 'Your affiliate account is disabled. Contact DPS Payments for help.');
        }

        Auth::guard(AffiliatePortalServiceProvider::GUARD)->login($account, $request->boolean('remember'));
        \App\Support\AffiliatePortal\Impersonation::forget();
        $request->session()->regenerate();
        $account->forceFill(['last_login_at' => now()])->save();

        return redirect()->intended(route('portal.deals.index'));
    }

    public function logout(Request $request)
    {
        $impersonating = \App\Support\AffiliatePortal\Impersonation::active();
        Auth::guard(AffiliatePortalServiceProvider::GUARD)->logout();
        \App\Support\AffiliatePortal\Impersonation::forget();
        $request->session()->regenerateToken();

        return $impersonating ? redirect()->route('admin.affiliates.index') : redirect()->route('portal.login');
    }

    public function showForgot()
    {
        return view('affiliate-portal.auth.forgot');
    }

    /**
     * Always answers the same way, so the form never reveals which accounts exist.
     */
    public function sendReset(Request $request)
    {
        $data = $request->validate(['login' => 'required|string|max:255'], [], ['login' => 'email or username']);
        $account = PortalAccount::findForLogin($data['login']);
        $email = $account?->affiliate?->email;

        if ($account && $email && $account->canSignIn()) {
            $token = Str::random(64);

            DB::table('portal_password_resets')->where('portal_account_id', $account->id)->delete();
            DB::table('portal_password_resets')->insert([
                'portal_account_id' => $account->id,
                'token' => hash('sha256', $token),
                'created_at' => now(),
            ]);

            PortalMailer::send($email, 'Reset your DPS Affiliate Portal password', implode("\n\n", [
                'Hi ' . $account->firstName() . ',',
                'Use this link to set a new password for the DPS Affiliate Portal. It works for ' . self::RESET_MINUTES . ' minutes.',
                route('portal.password.reset', $token),
                "If you didn't ask for this, you can ignore this email.",
                'DPS Payments',
            ]));
        }

        return back()->with('success', 'If that account exists, we emailed a reset link to its address.');
    }

    public function showReset(string $token)
    {
        return view('affiliate-portal.auth.reset', ['token' => $token, 'valid' => (bool) $this->resetRow($token)]);
    }

    public function reset(Request $request, string $token)
    {
        $data = $request->validate(['password' => 'required|string|min:8|max:100|confirmed']);
        $row = $this->resetRow($token);

        if (!$row) {
            return redirect()->route('portal.password.request')->with('error', 'This reset link has expired. Ask for a new one.');
        }

        $account = PortalAccount::findOrFail($row->portal_account_id);
        $account->password = $data['password'];
        $account->setRememberToken(Str::random(60));
        $account->save();

        DB::table('portal_password_resets')->where('portal_account_id', $account->id)->delete();

        return redirect()->route('portal.login')->with('success', 'Your password is updated. Sign in with the new one.');
    }

    private function resetRow(string $token): ?object
    {
        return DB::table('portal_password_resets')
            ->where('token', hash('sha256', $token))
            ->where('created_at', '>=', now()->subMinutes(self::RESET_MINUTES))
            ->first();
    }
}
