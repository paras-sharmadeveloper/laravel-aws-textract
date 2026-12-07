<?php

namespace App\Services\AffiliatePortal;

use App\Models\Affiliate;
use App\Models\AffiliatePortal\PortalAccount;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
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

        $username = PortalAccount::normalizeUsername($request->input('portal_username'));

        // New login with only a password: the username defaults to the affiliate's link
        if ($username === '' && !$account && filled($request->input('portal_password'))) {
            $username = PortalAccount::normalizeUsername($request->input('slug', $affiliate?->slug));
        }

        $request->merge(['portal_username' => $username]);

        $data = $request->validate([
            'portal_username' => [
                'nullable', 'string', 'min:3', 'max:60', 'regex:/^[a-z0-9._@-]+$/',
                Rule::unique('portal_accounts', 'username')->ignore($account?->id),
            ],
            'portal_password' => 'nullable|string|min:8|max:100',
        ], [
            'portal_username.regex' => 'The username may only contain lowercase letters, numbers, dots, dashes, underscores and @.',
            'portal_username.unique' => 'That username is already taken.',
        ]);

        // A new login needs a password; leaving both blank means "no portal login"
        if (!$account && filled($data['portal_username']) && blank($data['portal_password'] ?? null)) {
            throw ValidationException::withMessages(['portal_password' => 'Set a password to create the portal login.']);
        }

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
