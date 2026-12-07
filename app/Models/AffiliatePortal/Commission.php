<?php

namespace App\Models\AffiliatePortal;

use Illuminate\Database\Eloquent\Model;

class Commission extends Model
{
    public const STATUSES = ['upcoming' => 'Upcoming', 'paid' => 'Paid'];

    protected $table = 'portal_commissions';

    protected $fillable = [
        'affiliate_id', 'portal_deal_id', 'merchant_name', 'business_type', 'funded_at', 'funded_amount',
        'rate', 'amount', 'status', 'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'funded_at' => 'date',
            'paid_at' => 'date',
            'funded_amount' => 'decimal:2',
            'rate' => 'decimal:2',
            'amount' => 'decimal:2',
        ];
    }

    public function scopeForAffiliate($query, int $affiliateId)
    {
        return $query->where('affiliate_id', $affiliateId);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }
}
