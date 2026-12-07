<?php

namespace App\Support\AffiliatePortal;

use App\Models\AffiliatePortal\PortalAccount;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Welcome email for a new portal login. It carries a one-time link where the affiliate
 * chooses their own password, so the admin never has to set or share one.
 * Tokens live in portal_password_resets (hashed), like reset links, but last longer.
 */
class PortalInvite
{
    public const HOURS = 72;

    /**
     * Admin form: with "Email a welcome link" ticked and no password typed, give the new
     * login a random password nobody knows. The affiliate replaces it from the welcome link.
     */
    public static function prepare(Request $request, ?PortalAccount $account): void
    {
        if ($account || !$request->boolean('portal_invite') || filled($request->input('portal_password'))) {
            return;
        }

        if (blank($request->input('email'))) {
            throw ValidationException::withMessages(['portal_invite' => "Add the affiliate's email so we can send the welcome link."]);
        }

        $request->merge(['portal_password' => Str::random(40)]);
    }

    /** Email the welcome link. Returns false when there is no address or the mail fails. */
    public static function send(PortalAccount $account): bool
    {
        $email = $account->affiliate?->email;

        if (!$email) {
            return false;
        }

        $token = Str::random(64);
        DB::table('portal_password_resets')->where('portal_account_id', $account->id)->delete();
        DB::table('portal_password_resets')->insert([
            'portal_account_id' => $account->id,
            'token' => hash('sha256', $token),
            'created_at' => now(),
        ]);

        return PortalMailer::send($email, 'Your DPS Affiliate Portal is ready', implode("\n\n", [
            'Hi ' . $account->firstName() . ',',
            'Your DPS Affiliate Portal is ready. It is where you submit restaurant and bar deals, follow each one from referral to funding, and see your commissions.',
            'First, choose your password. This link works for ' . self::HOURS . ' hours and only once:',
            route('portal.welcome', $token),
            'After that, sign in any time at ' . route('portal.login') . ' with your email (' . $email . ') and your password.',
            'Questions? Just reply to this email or book a call with us from the portal.',
            "Welcome aboard,\nDPS Payments",
        ]));
    }

    /** The account a welcome link belongs to, while the link is still valid. */
    public static function account(string $token): ?PortalAccount
    {
        $row = DB::table('portal_password_resets')
            ->where('token', hash('sha256', $token))
            ->where('created_at', '>=', now()->subHours(self::HOURS))
            ->first();

        return $row ? PortalAccount::find($row->portal_account_id) : null;
    }
}
