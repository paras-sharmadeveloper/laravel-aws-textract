<?php

namespace App\Models\AffiliatePortal;

use Illuminate\Database\Eloquent\Model;

class PortalNotification extends Model
{
    protected $table = 'portal_notifications';

    protected $fillable = ['affiliate_id', 'portal_deal_id', 'title', 'body', 'waiting_on_you', 'read_at'];

    protected function casts(): array
    {
        return [
            'waiting_on_you' => 'boolean',
            'read_at' => 'datetime',
        ];
    }

    public function deal()
    {
        return $this->belongsTo(Deal::class, 'portal_deal_id');
    }

    public function scopeForAffiliate($query, int $affiliateId)
    {
        return $query->where('affiliate_id', $affiliateId);
    }

    public function scopeUnread($query)
    {
        return $query->whereNull('read_at');
    }
}
