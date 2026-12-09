<?php

namespace Tests\Feature\AffiliatePortal;

use App\Models\Affiliate;
use App\Models\Role;
use App\Models\User;
use App\Providers\AffiliatePortalServiceProvider;
use App\Support\AffiliatePortal\Impersonation;

/** Admin → Affiliates → "Log in as": the admin opens the affiliate's portal without their password. */
class ImpersonateTest extends PortalTestCase
{
    private function admin(): User
    {
        return User::create(['name' => 'Admin Ann', 'email' => 'admin@example.com', 'password' => 'Test-Pass-123', 'role_id' => Role::admin()->id]);
    }

    public function test_admin_logs_in_as_the_affiliate_and_goes_back(): void
    {
        $account = $this->makeAccount();
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('admin.affiliates.index'))
            ->assertSee(route('admin.affiliates.impersonate', $account->affiliate_id), false)->assertSee('Log in as');

        $this->post(route('admin.affiliates.impersonate', $account->affiliate_id))->assertRedirect(route('portal.deals.index'));
        $this->assertAuthenticatedAs($account, AffiliatePortalServiceProvider::GUARD);
        $this->assertAuthenticatedAs($admin, 'web');
        $this->assertNull($account->fresh()->last_login_at, 'Not counted as the affiliate signing in');

        $this->get(route('portal.deals.index'))->assertOk()
            ->assertSee('You are viewing the portal as <strong>Jane Doe</strong>', false)->assertSee('Back to admin');

        $this->post(route('portal.impersonate.stop'))->assertRedirect(route('admin.affiliates.index'));
        $this->assertGuest(AffiliatePortalServiceProvider::GUARD);
        $this->assertAuthenticatedAs($admin, 'web');
        $this->assertFalse(Impersonation::active());
    }

    public function test_logging_out_of_the_portal_while_viewing_goes_back_to_admin(): void
    {
        $account = $this->makeAccount();
        $this->actingAs($this->admin())->post(route('admin.affiliates.impersonate', $account->affiliate_id));

        $this->post(route('portal.logout'))->assertRedirect(route('admin.affiliates.index'));
        $this->assertGuest(AffiliatePortalServiceProvider::GUARD);
    }

    public function test_it_ends_when_the_admin_signs_out_of_the_admin_side(): void
    {
        $account = $this->makeAccount();
        $this->actingAs($this->admin())->post(route('admin.affiliates.impersonate', $account->affiliate_id));

        auth('web')->logout();
        $this->get(route('portal.deals.index'))->assertRedirect(route('portal.login'));
        $this->assertGuest(AffiliatePortalServiceProvider::GUARD);
    }

    public function test_the_affiliate_signing_in_themself_sees_no_bar(): void
    {
        $this->makeAccount();
        $this->post(route('portal.login.attempt'), ['login' => 'janedoe', 'password' => 'Secret-Pass-1'])->assertRedirect(route('portal.deals.index'));

        $this->get(route('portal.deals.index'))->assertOk()->assertDontSee('You are viewing the portal as');
    }

    public function test_no_login_or_disabled_affiliate_is_refused_and_others_cannot_use_it(): void
    {
        $admin = $this->admin();
        $noLogin = Affiliate::create(['name' => 'No Login', 'slug' => 'nologin', 'email' => 'n@example.com']);
        $this->actingAs($admin)->from(route('admin.affiliates.index'))->post(route('admin.affiliates.impersonate', $noLogin))
            ->assertRedirect(route('admin.affiliates.index'))->assertSessionHas('error');

        $disabled = $this->makeAccount('off', ['is_active' => false]);
        $this->post(route('admin.affiliates.impersonate', $disabled->affiliate_id))->assertSessionHas('error');
        $this->assertGuest(AffiliatePortalServiceProvider::GUARD);

        $viewer = User::create(['name' => 'V', 'email' => 'v@example.com', 'password' => 'Test-Pass-123', 'role_id' => Role::create(['name' => 'Viewer', 'permissions' => ['leads.view']])->id]);
        $this->actingAs($viewer)->post(route('admin.affiliates.impersonate', $this->makeAccount('jo')->affiliate_id))->assertForbidden();
        $this->assertGuest(AffiliatePortalServiceProvider::GUARD);
    }
}
