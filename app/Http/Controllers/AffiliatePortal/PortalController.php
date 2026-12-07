<?php

namespace App\Http\Controllers\AffiliatePortal;

use App\Http\Controllers\Controller;
use App\Models\AffiliatePortal\Deal;
use App\Models\AffiliatePortal\PortalAccount;
use App\Providers\AffiliatePortalServiceProvider;
use Illuminate\Support\Facades\Auth;

abstract class PortalController extends Controller
{
    protected function account(): PortalAccount
    {
        return Auth::guard(AffiliatePortalServiceProvider::GUARD)->user();
    }

    protected function affiliateId(): int
    {
        return (int) $this->account()->affiliate_id;
    }

    /** A deal of the signed-in affiliate, or 404 — never another affiliate's deal. */
    protected function findDeal(int|string $id): Deal
    {
        return Deal::forAffiliate($this->affiliateId())->findOrFail($id);
    }

    /** The affiliate's deals for "Related deal" pickers. */
    protected function dealOptions()
    {
        return Deal::forAffiliate($this->affiliateId())->latest('id')->get(['id', 'business_name']);
    }
}
