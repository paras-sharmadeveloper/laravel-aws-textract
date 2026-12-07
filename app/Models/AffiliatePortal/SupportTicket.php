<?php

namespace App\Models\AffiliatePortal;

use Illuminate\Database\Eloquent\Model;

class SupportTicket extends Model
{
    public const CATEGORIES = [
        'Missing deal', 'Deal status', 'Documents or upload issue', 'Commission or payment question',
        'Landing page or link', 'Portal or technical issue', 'Other',
    ];

    protected $table = 'portal_support_tickets';

    protected $fillable = [
        'affiliate_id', 'portal_deal_id', 'category', 'message', 'attachment_disk', 'attachment_path', 'attachment_name', 'status',
    ];

    public function deal()
    {
        return $this->belongsTo(Deal::class, 'portal_deal_id');
    }
}
