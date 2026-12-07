<?php

namespace Tests\Feature\AffiliatePortal;

use App\Models\Affiliate;
use App\Models\AffiliatePortal\Deal;
use App\Models\AffiliatePortal\PortalAccount;
use App\Providers\AffiliatePortalServiceProvider;
use App\Services\AffiliatePortal\DealService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

abstract class PortalTestCase extends TestCase
{
    use RefreshDatabase;

    protected function makeAccount(string $slug = 'janedoe', array $affiliate = []): PortalAccount
    {
        $aff = Affiliate::create($affiliate + ['name' => 'Jane Doe', 'slug' => $slug, 'email' => "{$slug}@example.com", 'phone' => '6465550100']);

        return PortalAccount::create(['affiliate_id' => $aff->id, 'username' => $slug, 'password' => 'Secret-Pass-1']);
    }

    protected function signIn(?PortalAccount $account = null): PortalAccount
    {
        $account ??= $this->makeAccount();
        $this->actingAs($account, AffiliatePortalServiceProvider::GUARD);

        return $account;
    }

    protected function makeDeal(PortalAccount $account, array $attributes = []): Deal
    {
        return app(DealService::class)->create($account->affiliate_id, $attributes + [
            'business_name' => 'Harbor Street Grill',
            'address' => '1 Harbor St, Queens, NY',
            'business_type' => 'Full-service restaurant',
            'owner_first_name' => 'Sam',
            'owner_last_name' => 'Lee',
            'owner_phone' => '6465550199',
            'owner_email' => 'sam@example.com',
        ]);
    }
}
