<?php

namespace App\Models\AffiliatePortal;

use Illuminate\Database\Eloquent\Model;

class DealEvent extends Model
{
    protected $table = 'portal_deal_events';

    protected $fillable = ['portal_deal_id', 'stage', 'occurred_at'];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime'];
    }

    public function deal()
    {
        return $this->belongsTo(Deal::class, 'portal_deal_id');
    }
}
