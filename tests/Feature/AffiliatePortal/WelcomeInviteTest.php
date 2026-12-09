<?php

namespace Tests\Feature\AffiliatePortal;

use App\Mail\LeadSubmittedMail;
use App\Models\Affiliate;
use App\Models\AffiliatePortal\PortalAccount;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

class WelcomeInviteTest extends PortalTestCase
{
    private function admin(): User
    {
        return User::create(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'Test-Pass-123', 'role_id' => Role::admin()->id]);
    }

    private function inviteLink(): string
    {
        $mail = Mail::sent(LeadSubmittedMail::class)->first();
        preg_match('#/portal/welcome/([A-Za-z0-9]{64})#', $mail->bodyText, $m);

        return $m[1];
    }

    public function test_admin_invite_creates_login_without_a_password_and_emails_a_welcome_link(): void
    {
        Mail::fake();

        $this->actingAs($this->admin())->post(route('admin.affiliates.store'), [
            'name' => 'John Smith', 'slug' => 'johnsmith', 'email' => 'john@example.com', 'portal_invite' => '1',
        ])->assertRedirect(route('admin.affiliates.index'));

        $account = PortalAccount::firstOrFail();
        $this->assertSame('john@example.com', $account->username);
        Mail::assertSent(LeadSubmittedMail::class, fn($m) => $m->hasTo('john@example.com') && $m->subjectLine === 'Your DPS Affiliate Portal is ready');

        $token = $this->inviteLink();
        $this->get(route('portal.welcome', $token))->assertOk()->assertSee('Welcome, John');

        $this->post(route('portal.welcome.store', $token), ['password' => 'My-Own-Pass-1', 'password_confirmation' => 'My-Own-Pass-1'])
            ->assertRedirect(route('portal.login'))->assertSessionHas('success');
        $this->assertTrue(Hash::check('My-Own-Pass-1', $account->fresh()->password));

        // One use only, then sign in with email + password
        $this->get(route('portal.welcome', $token))->assertSee('This link has expired');
        $this->post(route('portal.login.attempt'), ['login' => 'john@example.com', 'password' => 'My-Own-Pass-1'])->assertRedirect(route('portal.deals.index'));
    }

    public function test_invite_needs_an_email_and_expires_after_72_hours(): void
    {
        Mail::fake();
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.affiliates.store'), ['name' => 'No Email', 'slug' => 'noemail', 'portal_invite' => '1'])
            ->assertSessionHasErrors('email');
        $this->assertSame(0, Affiliate::count());

        $this->actingAs($admin)->post(route('admin.affiliates.store'), ['name' => 'John Smith', 'email' => 'john@example.com', 'portal_invite' => '1']);
        $token = $this->inviteLink();

        $this->travel(73)->hours();
        $this->get(route('portal.welcome', $token))->assertSee('This link has expired');
        $this->post(route('portal.welcome.store', $token), ['password' => 'My-Own-Pass-1', 'password_confirmation' => 'My-Own-Pass-1'])
            ->assertRedirect(route('portal.welcome', $token));
    }

    public function test_admin_typed_password_still_gets_a_welcome_email_and_unticked_without_password_means_no_login(): void
    {
        Mail::fake();
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.affiliates.store'), [
            'name' => 'John Smith', 'email' => 'john@example.com', 'portal_invite' => '0', 'portal_password' => 'Strong-Pass-9',
        ]);
        $this->assertTrue(Hash::check('Strong-Pass-9', PortalAccount::firstOrFail()->password));
        Mail::assertSentCount(1);

        $this->actingAs($admin)->post(route('admin.affiliates.store'), ['name' => 'Jane Roe', 'email' => 'jane@example.com', 'portal_invite' => '0']);
        $this->assertSame(1, PortalAccount::count());
        Mail::assertSentCount(1);
    }

    public function test_admin_form_shows_the_invite_box_only_for_a_new_login(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.affiliates.create'))->assertSee('Email a welcome link');

        $account = $this->makeAccount();
        $this->actingAs($admin)->get(route('admin.affiliates.edit', $account->affiliate_id))->assertDontSee('Email a welcome link');
    }
}
