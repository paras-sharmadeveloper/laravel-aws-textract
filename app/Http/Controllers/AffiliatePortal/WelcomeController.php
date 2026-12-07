<?php

namespace App\Http\Controllers\AffiliatePortal;

use App\Http\Controllers\Controller;
use App\Support\AffiliatePortal\PortalInvite;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * First sign-in: the affiliate opens the link from the welcome email and chooses a password.
 */
class WelcomeController extends Controller
{
    public function show(string $token)
    {
        $account = PortalInvite::account($token);

        return view('affiliate-portal.auth.welcome', ['token' => $token, 'account' => $account?->canSignIn() ? $account : null]);
    }

    public function store(Request $request, string $token)
    {
        $data = $request->validate(['password' => 'required|string|min:8|max:100|confirmed']);
        $account = PortalInvite::account($token);

        if (!$account || !$account->canSignIn()) {
            return redirect()->route('portal.welcome', $token);
        }

        $account->password = $data['password'];
        $account->setRememberToken(Str::random(60));
        $account->save();

        DB::table('portal_password_resets')->where('portal_account_id', $account->id)->delete();

        return redirect()->route('portal.login')
            ->withInput(['login' => $account->affiliate?->email ?: $account->username])
            ->with('success', 'Your password is set. Sign in with your email and new password.');
    }
}
