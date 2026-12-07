<?php

namespace Tests\Feature\AffiliatePortal;

use App\Models\Role;
use App\Models\User;
use App\Providers\AffiliatePortalServiceProvider;

class AuthTest extends PortalTestCase
{
    public function test_affiliate_signs_in_with_username_or_email(): void
    {
        $this->makeAccount('janedoe');

        $this->post(route('portal.login.attempt'), ['login' => 'JaneDoe', 'password' => 'Secret-Pass-1'])
            ->assertRedirect(route('portal.deals.index'));
        $this->assertAuthenticated(AffiliatePortalServiceProvider::GUARD);

        $this->post(route('portal.logout'))->assertRedirect(route('portal.login'));
        $this->assertGuest(AffiliatePortalServiceProvider::GUARD);

        $this->post(route('portal.login.attempt'), ['login' => 'janedoe@example.com', 'password' => 'Secret-Pass-1'])
            ->assertRedirect(route('portal.deals.index'));
    }

    public function test_wrong_password_is_rejected(): void
    {
        $this->makeAccount();

        $this->post(route('portal.login.attempt'), ['login' => 'janedoe', 'password' => 'nope'])->assertSessionHas('error');
        $this->assertGuest(AffiliatePortalServiceProvider::GUARD);
    }

    public function test_disabled_affiliate_cannot_sign_in_and_is_signed_out(): void
    {
        $account = $this->makeAccount();
        $account->affiliate->update(['is_active' => false]);

        $this->post(route('portal.login.attempt'), ['login' => 'janedoe', 'password' => 'Secret-Pass-1'])->assertSessionHas('error');

        $this->actingAs($account, AffiliatePortalServiceProvider::GUARD)
            ->get(route('portal.deals.index'))->assertRedirect(route('portal.login'));
    }

    public function test_guests_go_to_the_portal_login_not_the_admin_login(): void
    {
        $this->get(route('portal.deals.index'))->assertRedirect(route('portal.login'));
        $this->getJson(route('portal.places.search', ['q' => 'x']))->assertUnauthorized();
    }

    public function test_an_admin_session_does_not_open_the_portal(): void
    {
        $admin = User::create(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'Test-Pass-123', 'role_id' => Role::admin()->id]);

        $this->actingAs($admin)->get(route('portal.deals.index'))->assertRedirect(route('portal.login'));
    }

    public function test_login_is_rate_limited(): void
    {
        $this->makeAccount();

        foreach (range(1, 5) as $i) {
            $this->post(route('portal.login.attempt'), ['login' => 'janedoe', 'password' => 'wrong']);
        }

        $this->post(route('portal.login.attempt'), ['login' => 'janedoe', 'password' => 'Secret-Pass-1'])->assertStatus(429);
    }

    public function test_password_reset_flow(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        $account = $this->makeAccount();

        $this->post(route('portal.password.email'), ['login' => 'janedoe'])->assertSessionHas('success');
        $this->post(route('portal.password.email'), ['login' => 'nobody'])->assertSessionHas('success');

        // Swap the stored hash for a known token
        \Illuminate\Support\Facades\DB::table('portal_password_resets')->update(['token' => hash('sha256', 'known-token')]);

        $this->post(route('portal.password.update', 'known-token'), ['password' => 'Fresh-Pass-22', 'password_confirmation' => 'Fresh-Pass-22'])
            ->assertRedirect(route('portal.login'));
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('Fresh-Pass-22', $account->fresh()->password));

        // A used token does not work twice
        $this->post(route('portal.password.update', 'known-token'), ['password' => 'Other-Pass-33', 'password_confirmation' => 'Other-Pass-33'])
            ->assertRedirect(route('portal.password.request'));
    }
}
