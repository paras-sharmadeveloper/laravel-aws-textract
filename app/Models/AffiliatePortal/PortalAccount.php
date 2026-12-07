<?php

namespace App\Models\AffiliatePortal;

use App\Models\Affiliate;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Str;

/**
 * An affiliate's portal login. Created by an admin together with the affiliate's link.
 */
class PortalAccount extends Authenticatable
{
    public const BUSINESS_ROLES = ['MCA broker', 'Loan broker', 'Financial advisor', 'Other'];

    public const OWNER_COUNTS = ['1–10', '10–25', '25–50', '50–100', '100+'];

    protected $table = 'portal_accounts';

    protected $fillable = [
        'affiliate_id', 'username', 'password', 'company', 'city_state', 'business_role', 'owner_count',
        'email_updates', 'text_alerts', 'pending_email', 'last_login_at',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'email_updates' => 'boolean',
            'text_alerts' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    public function affiliate()
    {
        return $this->belongsTo(Affiliate::class);
    }

    public static function normalizeUsername(?string $username): string
    {
        return Str::lower(trim((string) $username));
    }

    /**
     * Sign-in accepts the username or the affiliate's contact email.
     */
    public static function findForLogin(string $login): ?self
    {
        $login = self::normalizeUsername($login);

        return static::where('username', $login)->first()
            ?? static::whereHas('affiliate', fn($q) => $q->whereRaw('LOWER(email) = ?', [$login]))->first();
    }

    public function canSignIn(): bool
    {
        return (bool) $this->affiliate?->is_active;
    }

    public function firstName(): string
    {
        return Str::before(trim((string) $this->affiliate?->name), ' ') ?: (string) $this->affiliate?->name;
    }

    public function lastName(): string
    {
        $name = trim((string) $this->affiliate?->name);

        return str_contains($name, ' ') ? trim(Str::after($name, ' ')) : '';
    }
}
