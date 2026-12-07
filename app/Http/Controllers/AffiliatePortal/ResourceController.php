<?php

namespace App\Http\Controllers\AffiliatePortal;

class ResourceController extends PortalController
{
    public function index()
    {
        return view('affiliate-portal.resources', ['account' => $this->account()->load('affiliate')]);
    }
}
