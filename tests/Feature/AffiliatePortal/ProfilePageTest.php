<?php

namespace Tests\Feature\AffiliatePortal;

class ProfilePageTest extends PortalTestCase
{
    public function test_profile_shows_saved_details_and_links(): void
    {
        $account = $this->signIn();
        $account->update(['company' => 'Doe Capital', 'city_state' => 'Brooklyn, NY', 'business_role' => 'Loan broker', 'owner_count' => '25–50', 'email_updates' => true, 'text_alerts' => false]);

        $this->get(route('portal.profile'))
            ->assertOk()
            ->assertSee('value="Jane"', false)
            ->assertSee('value="Doe"', false)
            ->assertSee('(646) 555-0100')
            ->assertSee('janedoe@example.com')
            ->assertSee('value="Doe Capital"', false)
            ->assertSee('<option value="Loan broker" selected>', false)
            ->assertSee('value="25–50" checked', false)
            ->assertSee('name="email_updates" value="1" checked', false)
            ->assertDontSee('name="text_alerts" value="1" checked', false)
            ->assertSee('Referred by <strong>Jane Doe</strong>', false)
            ->assertSee($account->affiliate->landingLink())
            ->assertSee($account->affiliate->link())
            ->assertSee('href="' . route('portal.profile') . '"', false);
    }

    public function test_saving_contact_info_and_errors(): void
    {
        $account = $this->signIn();

        $this->from(route('portal.profile'))->put(route('portal.profile.contact'), ['first_name' => 'Janet', 'last_name' => 'Roe', 'phone' => '(646) 555-0111'])
            ->assertRedirect(route('portal.profile'))->assertSessionHas('success');
        $this->assertSame('Janet Roe', $account->affiliate->fresh()->name);

        $this->from(route('portal.profile'))->put(route('portal.profile.contact'), ['first_name' => '', 'last_name' => 'Roe', 'phone' => 'abc']);
        $this->get(route('portal.profile'))
            ->assertSee('Enter a valid phone number.')
            ->assertSee('id="ph"', false)
            ->assertSee('aria-describedby=phoneError', false);
    }

    public function test_pending_email_and_password_errors_open_their_forms(): void
    {
        $account = $this->signIn();
        $account->update(['pending_email' => 'new@example.com']);

        $html = $this->get(route('portal.profile'))
            ->assertSee('Waiting for you to open the link we sent to <strong>new@example.com</strong>', false)
            ->assertSee('Send a new link')
            ->getContent();
        $this->assertMatchesRegularExpression('/id="emailChange"\s+open/', $html);

        $this->from(route('portal.profile'))->put(route('portal.profile.password'), ['current_password' => 'wrong', 'password' => 'Another-Pass-2', 'password_confirmation' => 'Another-Pass-2']);
        $html = $this->get(route('portal.profile'))->assertSee('Your current password is not correct.')->getContent();
        $this->assertMatchesRegularExpression('/id="passwordChange"\s+open/', $html);
    }

    public function test_notification_switches_save_as_json(): void
    {
        $account = $this->signIn();

        $this->putJson(route('portal.profile.notifications'), ['email_updates' => false, 'text_alerts' => true])->assertOk();
        $account->refresh();
        $this->assertFalse($account->email_updates);
        $this->assertTrue($account->text_alerts);
    }
}
