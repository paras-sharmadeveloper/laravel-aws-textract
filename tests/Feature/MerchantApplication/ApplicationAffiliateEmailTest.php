<?php

namespace Tests\Feature\MerchantApplication;

use App\Mail\LeadSubmittedMail;
use App\Models\Affiliate;
use App\Models\MerchantApplication\Application;
use App\Support\MailSettings;
use Illuminate\Support\Facades\Mail;

/** A merchant applies through an affiliate's link: the affiliate gets the "new submission" email right away. */
class ApplicationAffiliateEmailTest extends ApplicationTestCase
{
    private function configureMail(array $overrides = []): void
    {
        MailSettings::save(array_merge([
            'notify_affiliate' => true, 'host' => 'smtp.example.com', 'port' => 587, 'encryption' => 'tls',
            'username' => 'mailer@example.com', 'password' => 'smtp-secret-pass', 'verify_peer' => true, 'timeout' => 15,
            'from_address' => 'no-reply@example.com', 'from_name' => 'DPS Payments', 'reply_to' => 'support@example.com',
            'notify_team' => true, 'team_recipients' => 'owner@example.com', 'subject' => MailSettings::DEFAULT_SUBJECT,
            'body' => '', 'timezone' => 'America/New_York',
        ], $overrides));
    }

    public function test_the_affiliate_is_emailed_as_soon_as_the_application_comes_in(): void
    {
        Mail::fake();
        $this->configureMail();
        Affiliate::create(['name' => 'Jane Doe', 'slug' => 'janedoe', 'email' => 'jane@example.com']);
        $this->fakeApis();

        $this->post(route('apply.store'), $this->step1(['affiliate' => 'janedoe']))->assertRedirect();

        Mail::assertSent(LeadSubmittedMail::class, 1);
        Mail::assertSent(LeadSubmittedMail::class, fn(LeadSubmittedMail $m) => $m->hasTo('jane@example.com')
            && $m->subjectLine === 'New Submission Received: Bella Notte Trattoria'
            && str_contains($m->bodyText, 'Hi Jane,')
            && str_contains($m->bodyText, "Merchant: Sam Lee\nBusiness: Bella Notte Trattoria\nLocations: 1")
            && $m->designExtras['eyebrow'] === 'NEW SUBMISSION');
        $this->assertNotNull(Application::sole()->affiliate_notified_at);
    }

    public function test_changing_the_details_or_a_direct_application_sends_nothing_more(): void
    {
        Mail::fake();
        $this->configureMail();
        $this->fakeApis();

        // Direct (no affiliate): nobody to tell
        $this->post(route('apply.store'), $this->step1())->assertRedirect();
        Mail::assertNothingSent();

        // Through a link, then "Change details": still one email
        Affiliate::create(['name' => 'Jane Doe', 'slug' => 'janedoe', 'email' => 'jane@example.com']);
        $this->post(route('apply.store'), $this->step1(['affiliate' => 'janedoe', 'owner_email' => 'other@example.com', 'owner_phone' => '6465550111']))->assertRedirect();
        $application = Application::latest('id')->first();
        $this->put(route('apply.update', $application), $this->step1(['locations' => 2, 'owner_email' => 'other@example.com', 'owner_phone' => '6465550111']));

        Mail::assertSent(LeadSubmittedMail::class, 1);
    }

    public function test_off_in_the_email_settings_means_no_email(): void
    {
        Mail::fake();
        $this->configureMail(['notify_affiliate' => false]);
        Affiliate::create(['name' => 'Jane Doe', 'slug' => 'janedoe', 'email' => 'jane@example.com']);
        $this->fakeApis();

        $this->post(route('apply.store'), $this->step1(['affiliate' => 'janedoe']))->assertRedirect();

        Mail::assertNothingSent();
        $this->assertNull(Application::sole()->affiliate_notified_at);
    }
}
