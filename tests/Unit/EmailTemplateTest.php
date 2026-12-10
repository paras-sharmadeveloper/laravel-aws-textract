<?php

namespace Tests\Unit;

use App\Models\Affiliate;
use App\Models\AffiliatePortal\PortalAccount;
use App\Models\AffiliatePortal\SupportTicket;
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

    public function test_the_texts_are_the_same_as_before(): void
    {
        $this->assertSame(['Your DPS Affiliate Portal is ready', implode("\n\n", [
            'Hi Jane,',
            'Your DPS Affiliate Portal is ready. It is where you submit restaurant and bar deals, follow each one from referral to funding, and see your commissions.',
            'First, choose your password. This link works for 72 hours and only once:',
            'https://x.test/welcome/abc',
            'After that, sign in any time at https://x.test/portal/login with your email (jane@example.com) and your password.',
            'Questions? Just reply to this email or book a call with us from the portal.',
            "Welcome aboard,\nDPS Payments",
        ])], EmailTemplate::render('affiliate.welcome', ['firstName' => 'Jane', 'hours' => 72, 'link' => 'https://x.test/welcome/abc', 'loginUrl' => 'https://x.test/portal/login', 'email' => 'jane@example.com']));

        $this->assertSame(['Reset your DPS Affiliate Portal password', implode("\n\n", [
            'Hi Jane,', 'Use this link to set a new password for the DPS Affiliate Portal. It works for 60 minutes.', 'https://x.test/r', "If you didn't ask for this, you can ignore this email.", 'DPS Payments',
        ])], EmailTemplate::render('affiliate.password-reset', ['firstName' => 'Jane', 'minutes' => 60, 'link' => 'https://x.test/r']));

        // Names with & and quotes come through as written, not as HTML entities
        $this->assertSame(["Tom & Jerry's referred you to DPS Payments", implode("\n\n", [
            'Hi Rosa,', "Tom & Jerry's referred you to DPS Payments for upfront funding. Upload your documents here (about 2 minutes):", 'https://x.test/u/1?a=1&b=2', 'DPS Payments',
        ])], EmailTemplate::render('merchant.referral-upload-link', ['firstName' => 'Rosa', 'affiliateName' => "Tom & Jerry's", 'link' => 'https://x.test/u/1?a=1&b=2']));

        [$subject, $body] = EmailTemplate::render('merchant.agreement-signed', ['firstName' => 'Rosa', 'businessName' => 'Casa Lupita']);
        $this->assertSame('Your DPS Payments agreement is signed', $subject);
        $this->assertStringStartsWith("Hi Rosa,\n\nThank you for signing the Merchant Program Application and Agreement for Casa Lupita.", $body);
    }

    public function test_the_support_request_keeps_its_lines_together(): void
    {
        $affiliate = new Affiliate(['name' => 'Jane Doe', 'email' => 'jane@example.com', 'phone' => null]);
        $account = new PortalAccount(['username' => 'janedoe']);
        $ticket = (new SupportTicket())->forceFill(['id' => 7, 'category' => 'Commissions', 'message' => "Line one\nLine two", 'attachment_name' => null]);

        [$subject, $body] = EmailTemplate::render('admin.support-request', compact('ticket', 'account', 'affiliate'));

        $this->assertSame('Support request: Commissions · Jane Doe', $subject);
        $this->assertSame(implode("\n\n", [
            'New support request from the Affiliate Portal.',
            "Affiliate: Jane Doe\nEmail: jane@example.com\nUsername: janedoe",
            "Category: Commissions\nTicket: #7",
            "Message:\nLine one\nLine two",
        ]), $body);
    }
}
