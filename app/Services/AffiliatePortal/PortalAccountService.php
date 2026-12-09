<?php

namespace App\Services\AffiliatePortal;

use App\Models\Affiliate;
use App\Models\AffiliatePortal\PortalAccount;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Creates and updates an affiliate's portal login from the admin affiliate form.
 */
class PortalAccountService
{
    /**
     * Validate the login fields. Call before saving the affiliate so a bad login never half-saves.
     */
    public static function validate(Request $request, ?Affiliate $affiliate = null): array
    {
        $account = $affiliate ? PortalAccount::where('affiliate_id', $affiliate->id)->first() : null;
        \App\Support\AffiliatePortal\PortalInvite::prepare($request, $account);

        // The portal username is the affiliate's email (the form has no username field)
        $username = PortalAccount::normalizeUsername($request->input('email'));

        $data = $request->validate([
            'portal_password' => 'nullable|string|min:8|max:100',
        ]);

        // The email is the login: another affiliate's portal login must not use it
        if ($username !== '' && ($account || filled($data['portal_password'] ?? null))
            && PortalAccount::where('username', $username)->when($account, fn($q) => $q->whereKeyNot($account->id))->exists()) {
            throw ValidationException::withMessages(['email' => 'That email is already the portal login of another affiliate.']);
        }

        // No password and no welcome link: no portal login (yet)
        $data['portal_username'] = $username;

        return $data;
    }

    /**
     * Returns true when a login was created or changed.
     */
    public static function save(Affiliate $affiliate, array $data): bool
    {
        $account = PortalAccount::where('affiliate_id', $affiliate->id)->first();
        $password = $data['portal_password'] ?? null;
        $username = ($data['portal_username'] ?? null) ?: $account?->username;
        // The username follows the email: an existing login takes the new email

        if (!$account && (blank($password) || blank($username))) {
            return false;
        }

        $attributes = ['username' => $username];

        if (filled($password)) {
            $attributes['password'] = $password;
        }

        if ($account) {
            $account->fill($attributes);
            $changed = $account->isDirty();

            if (filled($password)) {
                // A new password signs the affiliate out of other devices
                $account->setRememberToken(null);
            }

            $account->save();

            return $changed;
        }

        \App\Support\AffiliatePortal\PortalInvite::send(PortalAccount::create($attributes + ['affiliate_id' => $affiliate->id]));

        return true;
    }
}
