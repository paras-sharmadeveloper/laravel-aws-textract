<?php

namespace Tests\Unit;

use App\Models\Affiliate;
use App\Models\AffiliatePortal\PortalAccount;
use App\Models\AffiliatePortal\SupportTicket;
use App\Support\EmailDesign;
use App\Support\EmailTemplate;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** Every email's text lives in resources/views/emails/{admin,affiliate,merchant}; it renders exactly as before. */
class EmailTemplateTest extends TestCase
{
    public function test_every_template_starts_with_a_subject(): void
    {
        $files = collect(['admin', 'affiliate', 'merchant'])->flatMap(fn($dir) => File::files(resource_path("views/emails/{$dir}")));
        $this->assertCount(7, $files);

        foreach ($files as $file) {
            $this->assertMatchesRegularExpression('/^(\{\{--.*?--\}\}\s*)?Subject: /s', $file->getContents(), $file->getFilename());
        }
    }

    public function test_the_welcome_email_follows_the_client_design(): void
    {
        [$subject, $body] = EmailTemplate::render('affiliate.welcome', ['firstName' => 'Jane', 'hours' => 72, 'link' => 'https://x.test/welcome/abc', 'loginUrl' => 'https://x.test/portal/login', 'email' => 'jane@example.com']);
        $this->assertSame('Your DPS Affiliate Portal is ready', $subject);

        $design = EmailDesign::parse($body);
        $this->assertSame('AFFILIATE PORTAL', $design['eyebrow']);
        $this->assertSame('Choose your password to get started. Your setup link works for 72 hours.', $design['preview']);
        $this->assertSame('Welcome aboard, *Jane.*', $design['headline']);
        $this->assertSame(['paragraph', 'paragraph', 'button', 'box', 'box', 'note'], array_column($design['blocks'], 'type'));
        $this->assertSame(['type' => 'button', 'label' => 'Choose your password', 'url' => 'https://x.test/welcome/abc'], $design['blocks'][2]);
        $this->assertTrue($design['blocks'][3]['dark']);
        $this->assertSame('YOUR SIGN-IN', $design['blocks'][3]['title']);
        $this->assertSame(['row', 'row'], array_column($design['blocks'][3]['items'], 'type'));
        $this->assertSame(['1', '2', '3'], array_column($design['blocks'][4]['items'], 'number'));

        // The email as sent: logo, label, gold heading, button, boxes, footer; and a plain-text part
        $mail = new \App\Mail\LeadSubmittedMail($subject, $body);
        $mail->assertSeeInHtml(asset('images/dps-payments-logo-light.png'), false)
            ->assertSeeInHtml('AFFILIATE PORTAL')
            ->assertSeeInHtml('Welcome aboard, <span style="font-style:italic; color:#8F7431;">Jane.</span>', false)
            ->assertSeeInHtml('href="https://x.test/welcome/abc"', false)
            ->assertSeeInHtml('Choose your password &rarr;', false)
            ->assertSeeInHtml('<strong style="color:#151A16;">72 hours</strong>', false)
            ->assertSeeInHtml('PAYMENTS &middot; CAPITAL ADVISORY', false)
            ->assertSeeInText("Choose your password: https://x.test/welcome/abc")
            ->assertSeeInText("GET STARTED\n1. Set your password. Use the button above. It takes a minute.");
    }

    public function test_names_with_marks_or_html_come_through_as_written(): void
    {
        [$subject, $body] = EmailTemplate::render('merchant.referral-upload-link', ['firstName' => 'Rosa', 'affiliateName' => "Tom & Jerry's <b>", 'link' => 'https://x.test/u/1?a=1&b=2']);
        $this->assertSame("Tom & Jerry's <b> referred you to DPS Payments", $subject);

        $mail = new \App\Mail\LeadSubmittedMail($subject, $body);
        $mail->assertSeeInHtml('Tom &amp; Jerry&#039;s &lt;b&gt; referred you', false)
            ->assertSeeInHtml('href="https://x.test/u/1?a=1&amp;b=2"', false);
    }

    public function test_the_team_lead_email_gets_the_client_design_around_its_editable_text(): void
    {
        $values = ['business_name' => 'Jane Bakery', 'number_of_locations' => '3', 'affiliate_full_name' => 'Jhon Rocha'];
        $text = \App\Support\MailSettings::DEFAULT_TEAM_BODY;
        $text = \App\Support\MailSettings::render($text, $values + ['submission_link' => 'https://x.test/admin/leads/5']);

        $mail = (new \App\Mail\LeadSubmittedMail('New Submission', $text))->withDesign(EmailDesign::forLead(true, $values));
        $mail->assertSeeInHtml('NEW SUBMISSION')
            ->assertSeeInHtml('Jane Bakery <span style="font-style:italic; color:#8F7431;">· 3 location(s)</span>', false)
            ->assertSeeInHtml('Jane Bakery (3 location(s)) via Jhon Rocha. Same-day response required.')
            // CAPITAL titles become the MERCHANT / AFFILIATE boxes, the link line the button
            ->assertSeeInHtml('letter-spacing:3px; color:#7A6128;">MERCHANT</td>', false)
            ->assertSeeInHtml('letter-spacing:3px; color:#7A6128;">AFFILIATE</td>', false)
            ->assertSeeInHtml('View submission and files &rarr;', false)
            ->assertSeeInHtml('href="https://x.test/admin/leads/5"', false);
    }

    public function test_the_support_request_keeps_its_details_in_boxes(): void
    {
        $affiliate = new Affiliate(['name' => 'Jane Doe', 'email' => 'jane@example.com', 'phone' => null]);
        $account = new PortalAccount(['username' => 'janedoe']);
        $ticket = (new SupportTicket())->forceFill(['id' => 7, 'category' => 'Commissions', 'message' => "Line one\nLine two", 'attachment_name' => null]);

        [$subject, $body] = EmailTemplate::render('admin.support-request', compact('ticket', 'account', 'affiliate'));

        $this->assertSame('Support request: Commissions · Jane Doe', $subject);
        $this->assertStringContainsString("AFFILIATE\nName: Jane Doe\nEmail: jane@example.com\nUsername: janedoe", $body);
        $this->assertStringContainsString("REQUEST\nCategory: Commissions\nTicket: #7", $body);
        $this->assertStringContainsString("MESSAGE\nLine one\nLine two", $body);
    }
}
