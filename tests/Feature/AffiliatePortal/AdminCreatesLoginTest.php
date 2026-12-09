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
            'name' => 'John Smith', 'slug' => 'johnsmith', 'email' => 'John.Smith@Example.com', 'portal_password' => 'Strong-Pass-9',
        ])->assertRedirect(route('admin.affiliates.index'));

        // The email is the username
        $account = PortalAccount::firstOrFail();
        $this->assertSame('john.smith@example.com', $account->username);
        $this->assertSame(Affiliate::where('slug', 'johnsmith')->value('id'), $account->affiliate_id);
        $this->assertTrue(Hash::check('Strong-Pass-9', $account->password));
    }

    public function test_the_email_is_required_and_the_form_has_no_username_field(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('admin.affiliates.store'), ['name' => 'John Smith', 'portal_password' => 'Strong-Pass-9'])
            ->assertSessionHasErrors('email');
        $this->assertSame(0, Affiliate::count());

        $this->get(route('admin.affiliates.create'))->assertDontSee('name="portal_username"', false)->assertSee('It is also their Affiliate Portal username.');
    }

    public function test_no_password_means_no_login_and_affiliate_still_saves(): void
    {
        $this->actingAs($this->admin())->post(route('admin.affiliates.store'), ['name' => 'John Smith', 'email' => 'john@example.com']);

        $this->assertSame(1, Affiliate::count());
        $this->assertSame(0, PortalAccount::count());
    }

    public function test_an_email_already_used_as_a_login_and_a_short_password_are_rejected(): void
    {
        $this->makeAccount()->update(['username' => 'john@example.com']);
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.affiliates.store'), ['name' => 'John Smith', 'email' => 'John@example.com', 'portal_password' => 'Strong-Pass-9'])
            ->assertSessionHasErrors(['email' => 'That email is already the portal login of another affiliate.']);
        $this->post(route('admin.affiliates.store'), ['name' => 'John Smith', 'email' => 'new@example.com', 'portal_password' => 'short'])
            ->assertSessionHasErrors('portal_password');
        $this->assertSame(1, Affiliate::count());
    }

    public function test_edit_keeps_password_when_blank_and_changes_it_when_set_and_the_username_follows_the_email(): void
    {
        $account = $this->makeAccount('janedoe');
        $admin = $this->admin();
        $payload = ['name' => 'Jane Doe', 'slug' => 'janedoe', 'email' => 'jane.new@example.com'];

        $this->actingAs($admin)->put(route('admin.affiliates.update', $account->affiliate_id), $payload)->assertRedirect();
        $this->assertTrue(Hash::check('Secret-Pass-1', $account->fresh()->password));
        $this->assertSame('jane.new@example.com', $account->fresh()->username);

        $this->actingAs($admin)->put(route('admin.affiliates.update', $account->affiliate_id), $payload + ['portal_password' => 'Brand-New-Pass'])->assertRedirect();
        $this->assertTrue(Hash::check('Brand-New-Pass', $account->fresh()->password));
        $this->post(route('portal.login.attempt'), ['login' => 'jane.new@example.com', 'password' => 'Brand-New-Pass'])->assertRedirect(route('portal.deals.index'));
    }

    public function test_slug_portal_is_reserved(): void
    {
        $this->actingAs($this->admin())->post(route('admin.affiliates.store'), ['name' => 'Portal', 'slug' => 'portal', 'email' => 'p@example.com'])
            ->assertSessionHasErrors('slug');
    }

    public function test_the_create_form_is_its_own_page_and_the_sidebar_has_both_links(): void
    {
        $this->actingAs($this->admin());

        $this->get(route('admin.affiliates.index'))->assertOk()
            ->assertDontSee('action="' . route('admin.affiliates.store') . '"', false)
            ->assertSee('href="' . route('admin.affiliates.create') . '"', false)
            ->assertSeeInOrder(['Affiliate list', 'Create affiliate']);

        $this->get(route('admin.affiliates.create'))->assertOk()
            ->assertSee('action="' . route('admin.affiliates.store') . '"', false)
            ->assertSee('<h1>Create affiliate</h1>', false);

        // A mistake keeps the admin on the create page
        $this->from(route('admin.affiliates.create'))->post(route('admin.affiliates.store'), ['name' => 'No Email'])
            ->assertRedirect(route('admin.affiliates.create'))->assertSessionHasErrors('email');
    }
}
