<?php

namespace App\Models\AffiliatePortal;

use Illuminate\Database\Eloquent\Model;

class CallBooking extends Model
{
    public const TOPICS = ['A specific deal', 'How the program works', 'Commissions', 'Getting more deals funded', 'Something else'];

    protected $table = 'portal_call_bookings';

    protected $fillable = ['affiliate_id', 'portal_deal_id', 'topic', 'starts_at', 'timezone', 'status', 'ghl_appointment_id', 'error'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime'];
    }

    public function deal()
    {
        return $this->belongsTo(Deal::class, 'portal_deal_id');
    }
}
