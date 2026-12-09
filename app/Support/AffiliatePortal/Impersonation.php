<?php

namespace App\Support\AffiliatePortal;

use Illuminate\Support\Facades\Auth;

/**
 * An admin viewing the portal as an affiliate ("Log in as" on Admin → Affiliates).
 * The admin stays signed in to the admin side; the session remembers who is impersonating.
 */
class Impersonation
{
    public const SESSION_KEY = 'portal_impersonator';

    /** @return array{id: int, name: string}|null The admin viewing the portal, or null for the affiliate themself */
    public static function admin(): ?array
    {
        return session(self::SESSION_KEY);
    }

    public static function active(): bool
    {
        return self::admin() !== null;
    }

    /** The admin who started it is still signed in to the admin side */
    public static function adminStillSignedIn(): bool
    {
        return (int) Auth::guard('web')->id() === (int) (self::admin()['id'] ?? 0);
    }

    public static function forget(): void
    {
        session()->forget(self::SESSION_KEY);
    }
}
