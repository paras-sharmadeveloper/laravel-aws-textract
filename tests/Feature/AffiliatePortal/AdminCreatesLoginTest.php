<?php

namespace Tests\Feature\AffiliatePortal;

use App\Models\Affiliate;
use App\Models\AffiliatePortal\PortalAccount;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

class AdminCreatesLoginTest extends PortalTestCase
{
    private function admin(): User
    {
        return User::create(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'Test-Pass-123', 'role_id' => Role::admin()->id]);
    }

    public function test_admin_creates_the_portal_login_with_the_affiliate(): void
    {
        $this->actingAs($this->admin())->post(route('admin.affiliates.store'), [
            'name' => 'John Smith', 'slug' => 'johnsmith', 'portal_username' => 'John.Smith', 'portal_password' => 'Strong-Pass-9',
        ])->assertRedirect(route('admin.affiliates.index'));

        $account = PortalAccount::firstOrFail();
        $this->assertSame('john.smith', $account->username);
        $this->assertSame(Affiliate::where('slug', 'johnsmith')->value('id'), $account->affiliate_id);
        $this->assertTrue(Hash::check('Strong-Pass-9', $account->password));
    }

    public function test_username_defaults_to_the_link(): void
    {
        $this->actingAs($this->admin())->post(route('admin.affiliates.store'), ['name' => 'John Smith', 'portal_password' => 'Strong-Pass-9']);

        $this->assertSame('johnsmith', PortalAccount::firstOrFail()->username);
    }

    public function test_no_password_means_no_login_and_affiliate_still_saves(): void
    {
        $this->actingAs($this->admin())->post(route('admin.affiliates.store'), ['name' => 'John Smith']);

        $this->assertSame(1, Affiliate::count());
        $this->assertSame(0, PortalAccount::count());
    }

    public function test_username_without_password_is_rejected_before_saving_the_affiliate(): void
    {
        $this->actingAs($this->admin())->post(route('admin.affiliates.store'), ['name' => 'John Smith', 'portal_username' => 'john'])
            ->assertSessionHasErrors('portal_password');

        $this->assertSame(0, Affiliate::count());
    }

    public function test_duplicate_username_and_short_password_are_rejected(): void
    {
        $this->makeAccount('taken');

        $this->actingAs($this->admin())->post(route('admin.affiliates.store'), [
            'name' => 'John Smith', 'portal_username' => 'taken', 'portal_password' => 'short',
        ])->assertSessionHasErrors(['portal_username', 'portal_password']);
    }

    public function test_edit_keeps_password_when_blank_and_changes_it_when_set(): void
    {
        $account = $this->makeAccount('janedoe');
        $admin = $this->admin();
        $payload = ['name' => 'Jane Doe', 'slug' => 'janedoe', 'portal_username' => 'janedoe'];

        $this->actingAs($admin)->put(route('admin.affiliates.update', $account->affiliate_id), $payload)->assertRedirect();
        $this->assertTrue(Hash::check('Secret-Pass-1', $account->fresh()->password));

        $this->actingAs($admin)->put(route('admin.affiliates.update', $account->affiliate_id), $payload + ['portal_password' => 'Brand-New-Pass'])->assertRedirect();
        $this->assertTrue(Hash::check('Brand-New-Pass', $account->fresh()->password));
    }

    public function test_slug_portal_is_reserved(): void
    {
        $this->actingAs($this->admin())->post(route('admin.affiliates.store'), ['name' => 'Portal', 'slug' => 'portal'])
            ->assertSessionHasErrors('slug');
    }
}
