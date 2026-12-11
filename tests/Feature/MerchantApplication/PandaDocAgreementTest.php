<?php

namespace Tests\Feature\MerchantApplication;

use App\Models\MerchantApplication\Application;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;

/** The agreement made in PandaDoc from the template, with Step 1 filled in. */
class PandaDocAgreementTest extends ApplicationTestCase
{
    private const PD = 'https://api.pandadoc.com/public/v1';

    protected function setUp(): void
    {
        parent::setUp();
        Sleep::fake();
        config([
            'merchant-application.agreement_provider' => 'pandadoc',
            'merchant-application.pandadoc.api_key' => 'test-pd-key',
            'merchant-application.pandadoc.template_id' => 'tpl-pd',
        ]);
    }

    /** Google + GHL as usual, and PandaDoc: create, then status (404 while it is being made), send, details. */
    private function fakePandaDoc(array $statuses = ['document.draft'], string $link = 'https://app.pandadoc.com/document/v2?token=abc', $send = null, ?array $recipients = null): void
    {
        $this->fakeApis();
        Http::fake([
            self::PD . '/documents/pd-1/send' => $send ?? Http::response(['id' => 'pd-1', 'status' => 'document.sent',
                'recipients' => [['email' => 'sam@example.com', 'role' => 'Client', 'recipient_type' => 'signer', 'shared_link' => $link]]]),
            self::PD . '/documents/pd-1/download' => Http::response("%PDF-1.7 signed agreement", 200, ['Content-Type' => 'application/pdf']),
            self::PD . '/documents/pd-1/details' => Http::response(['recipients' => $recipients ?? [['role' => 'Client', 'shared_link' => $link]]]),
            self::PD . '/documents/pd-1' => Http::sequence(array_map(
                fn($s) => $s === 404 ? Http::response([], 404) : Http::response(['id' => 'pd-1', 'status' => $s]),
                $statuses
            ))->whenEmpty(Http::response(['id' => 'pd-1', 'status' => end($statuses)])),
            self::PD . '/documents' => Http::response(['id' => 'pd-1', 'status' => 'document.uploaded'], 201),
        ]);
    }

    public function test_step_one_makes_the_document_filled_in_and_step_two_opens_with_the_signing_link(): void
    {
        $this->fakePandaDoc([404, 'document.draft']);

        $this->post(route('apply.store'), $this->step1())->assertRedirect();
        $application = Application::firstOrFail();

        $this->assertSame('pandadoc', $application->agreement_provider);
        $this->assertSame('pd-1', $application->ghl_document_id);
        $this->assertSame('https://app.pandadoc.com/document/v2?token=abc', $application->ghl_sign_url);
        $this->assertNull($application->ghl_error);

        Http::assertSent(function (Request $r) {
            if ($r->url() !== self::PD . '/documents' || $r->method() !== 'POST') {
                return false;
            }

            return $r->header('Authorization')[0] === 'API-Key test-pd-key'
                && $r['template_uuid'] === 'tpl-pd'
                && $r['recipients'] === [['email' => 'sam@example.com', 'first_name' => 'Sam', 'last_name' => 'Lee', 'role' => 'Client']]
                && $r['fields'] === [
                    'Person.FirstName' => ['value' => 'Sam'],
                    'Person.LastName' => ['value' => 'Lee'],
                    'Person.Name' => ['value' => 'Sam Lee'],
                    'Person.Email' => ['value' => 'sam@example.com'],
                    'Person.Phone' => ['value' => '+1 (646) 555-0199'],
                    'Organization.DBA' => ['value' => 'Bella Notte Trattoria'],
                    'Organization.Business_Phone' => ['value' => '+1 (646) 555-0199'],
                    'Organization.Address.House' => ['value' => '12'],
                    'Organization.Address.Street' => ['value' => 'Court Street'],
                    'Organization.Address.City' => ['value' => 'Brooklyn'],
                    'Organization.Address.State' => ['value' => 'NY'],
                    'Organization.Address.ZIP' => ['value' => '11201'],
                    'Deal.Affiliate.Name' => ['value' => 'DPS Payments'],
                ];
        });
        // Sent once, by PandaDoc's email too (not silent); GHL sends nothing
        Http::assertSent(fn(Request $r) => $r->url() === self::PD . '/documents/pd-1/send' && $r['silent'] === false);
        // No GHL contact and no GHL agreement: Step 1 is only saved here
        Http::assertNotSent(fn(Request $r) => str_contains($r->url(), '/proposals/templates/send') || str_contains($r->url(), '/contacts/upsert'));
        $this->assertNull($application->ghl_contact_id);

        // No "Open and sign" button: the owner signs from PandaDoc's email
        $this->get(route('apply.show', $application))->assertOk()
            ->assertSee('data-state="emailed"', false)
            ->assertSee('We emailed your agreement to sam@example.com.')
            ->assertDontSee('Open and sign the agreement')
            ->assertDontSee('https://app.pandadoc.com/document/v2?token=abc', false);
    }

    public function test_completed_in_pandadoc_marks_the_application_signed(): void
    {
        Queue::fake();
        $this->fakePandaDoc(['document.draft', 'document.completed']);

        $this->post(route('apply.store'), $this->step1())->assertRedirect();
        $application = Application::firstOrFail();
        $this->assertFalse($application->isSigned());

        // The page checks at most every 8 seconds
        $this->travel(10)->seconds();
        $this->getJson(route('apply.status', $application))->assertOk()->assertJson(['signed' => true]);
        $this->assertSame('signed', $application->fresh()->status);
    }

    public function test_a_pandadoc_failure_shows_try_again(): void
    {
        $this->fakeApis();
        Http::fake([self::PD . '/*' => Http::response(['detail' => 'bad'], 400)]);

        $this->post(route('apply.store'), $this->step1())->assertRedirect();
        $application = Application::firstOrFail();

        $this->assertNull($application->ghl_document_id);
        $this->assertNotNull($application->ghl_error);
        $this->getJson(route('apply.status', $application))->assertJson(['agreement_sent' => false])
            ->assertJsonPath('error', "We couldn't prepare your agreement just now. Please try again.");
    }

    public function test_the_scheduled_check_moves_signed_agreements_on(): void
    {
        Queue::fake();
        $this->fakePandaDoc(['document.completed']);
        $application = $this->signedApplication(['signed_at' => null, 'status' => 'step1_done', 'ghl_document_id' => 'pd-1',
            'agreement_provider' => 'pandadoc', 'ghl_sign_url' => 'https://app.pandadoc.com/document/v2?token=abc']);
        // An old GHL agreement is not checked here
        $this->signedApplication(['signed_at' => null, 'status' => 'step1_done', 'ghl_document_id' => 'doc-old']);

        $this->artisan('merchant-application:check-agreements')->expectsOutput('Checked 1 agreement(s).')->assertSuccessful();

        $this->assertTrue($application->fresh()->isSigned());
    }

    private function webhook(array $events, ?string $signature = null)
    {
        $body = json_encode($events);

        return $this->call('POST', route('apply.pandadoc-webhook', ['signature' => $signature ?? hash_hmac('sha256', $body, 'pd-hook-key')]),
            [], [], [], ['CONTENT_TYPE' => 'application/json'], $body);
    }

    public function test_the_webhook_marks_the_agreement_signed_and_emails_the_upload_link(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        config(['merchant-application.pandadoc.webhook_key' => 'pd-hook-key']);
        $this->fakePandaDoc(['document.completed']);
        $application = $this->signedApplication(['signed_at' => null, 'status' => 'step1_done', 'ghl_document_id' => 'pd-1',
            'agreement_provider' => 'pandadoc', 'ghl_sign_url' => 'https://app.pandadoc.com/document/v2?token=abc']);
        $events = [['event' => 'document_state_changed', 'data' => ['id' => 'pd-1', 'status' => 'document.completed']]];

        // A wrong signature changes nothing
        $this->webhook($events, 'wrong')->assertForbidden();
        $this->assertFalse($application->fresh()->isSigned());

        $this->webhook($events)->assertNoContent();
        $this->assertTrue($application->fresh()->isSigned());

        // The confirmation email carries a working link to upload the documents
        $link = null;
        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\MerchantApplication\ApplicationSignedMail::class, function ($mail) use (&$link) {
            return (bool) preg_match('~\[Upload your documents\]\((http[^)]+)\)~', $mail->bodyText, $m) && ($link = $m[1]);
        });
        // The attachment is PandaDoc's signed agreement, not our generated confirmation
        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\MerchantApplication\ApplicationSignedMail::class, fn($mail) => $mail->pdf === '%PDF-1.7 signed agreement'
            && $mail->attachments()[0]->as === 'DPS-Merchant-Agreement-bella-notte-trattoria.pdf'
            && str_contains($mail->bodyText, 'A copy of your signed agreement is attached'));
        $token = basename(parse_url($link, PHP_URL_PATH));
        $this->assertSame($application->id, \App\Services\MerchantApplication\ApplicationService::findByUploadToken($token)?->id);
        $this->assertNull($application->fresh()->documents_method);
    }

    public function test_the_webhook_is_off_without_a_key(): void
    {
        config(['merchant-application.pandadoc.webhook_key' => null]);
        $this->webhook([['data' => ['id' => 'pd-1']]], 'x')->assertNotFound();
    }

    public function test_the_owner_check_uses_pipedrive_and_blocks_an_open_deal(): void
    {
        $pd = 'https://acme.pipedrive.com/v1';
        config(['affiliate-portal-pipedrive.enabled' => true, 'services.pipedrive.base_url' => $pd,
            'services.pipedrive.api_key' => 'test-token', 'services.pipedrive.owner_id' => 7]);
        $this->fakePandaDoc();
        Http::fake([
            $pd . '/organizations/search*' => Http::response(['data' => ['items' => []]]),
            // Found by phone (+1 and 10 digits); a different number with the same digits elsewhere is ignored
            $pd . '/persons/search*' => function (Request $r) {
                parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $q);

                return Http::response(['data' => ['items' => $q['fields'] === 'phone'
                    ? [['item' => ['id' => 41, 'emails' => ['other@example.com'], 'phones' => ['+1 (646) 555-0199']]],
                       ['item' => ['id' => 42, 'emails' => [], 'phones' => ['+44 7700 900199']]]]
                    : []]]);
            },
            $pd . '/persons/41/deals*' => Http::response(['data' => [['id' => 900, 'status' => 'open']]]),
        ]);

        $this->post(route('apply.store'), $this->step1())
            ->assertSessionHasErrors(['pipeline' => 'This business is already working with our sales team. Your account executive will follow up with you directly.']);
        $this->assertSame(0, Application::count());
        Http::assertNotSent(fn(Request $r) => str_contains($r->url(), 'leadconnectorhq.com'));
        Http::assertNotSent(fn(Request $r) => str_contains($r->url(), '/persons/42/'));
    }

    public function test_one_upload_link_for_the_signed_email_and_finish_later(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        $application = $this->signedApplication(['agreement_provider' => 'pandadoc', 'ghl_document_id' => 'pd-1']);
        $service = app(\App\Services\MerchantApplication\ApplicationService::class);

        $first = $service->uploadLinkFor($application);
        $this->travel(3)->days();
        $again = $service->sendUploadLink($application->fresh());

        $this->assertSame($first, $again);
        // Sending it again gives it the full days again
        $this->assertTrue($application->fresh()->upload_token_expires_at->gt(now()->addDays(6)));
        $this->get($first)->assertRedirect();
        $this->assertStringNotContainsString(basename($first), json_encode($application->fresh()->toArray()));
    }

    public function test_the_agreement_is_sent_as_the_configured_sender(): void
    {
        config(['merchant-application.pandadoc.sender_email' => 'submit@example.com']);
        $this->fakePandaDoc([404, 'document.draft']);

        $this->post(route('apply.store'), $this->step1())->assertRedirect();

        Http::assertSent(fn(Request $r) => $r->url() === self::PD . '/documents/pd-1/send'
            && $r['silent'] === false
            && $r['sender'] === ['email' => 'submit@example.com']);
        // The document is that user's too, so it shows under their name in PandaDoc
        Http::assertSent(fn(Request $r) => $r->url() === self::PD . '/documents' && $r['owner'] === ['email' => 'submit@example.com']);
    }

    public function test_without_a_configured_sender_the_key_owner_sends_it(): void
    {
        config(['merchant-application.pandadoc.sender_email' => null]);
        $this->fakePandaDoc([404, 'document.draft']);

        $this->post(route('apply.store'), $this->step1())->assertRedirect();

        Http::assertSent(fn(Request $r) => $r->url() === self::PD . '/documents/pd-1/send' && !isset($r['sender']));
        Http::assertSent(fn(Request $r) => $r->url() === self::PD . '/documents' && !isset($r['owner']));
    }

    public function test_a_refused_send_shows_the_error_and_try_again_sends_it(): void
    {
        // Sandbox: PandaDoc refuses a recipient outside the sender's email domain, then sends on "Try again"
        $this->fakePandaDoc(['document.draft'], send: Http::sequence()
            ->push(['type' => 'request_error', 'detail' => 'Recipient domain not allowed'], 403)
            ->push(['id' => 'pd-1', 'status' => 'document.sent', 'recipients' => [['role' => 'Client', 'shared_link' => 'https://app.pandadoc.com/document/v2?token=abc']]]));

        $this->post(route('apply.store'), $this->step1())->assertRedirect();
        $application = Application::firstOrFail();

        $this->assertNotNull($application->ghl_error);
        $this->assertNull($application->ghl_sign_url);
        // Refused once: Step 1 stops waiting instead of asking again
        $this->assertCount(1, Http::recorded(fn(Request $r) => str_ends_with($r->url(), '/send')));
        $this->get(route('apply.show', $application))->assertSee('data-state="error"', false);

        $this->postJson(route('apply.agreement', $application))->assertJson(['error' => null, 'sign_url' => 'https://app.pandadoc.com/document/v2?token=abc']);
    }

    public function test_when_pandadoc_has_no_pdf_yet_the_email_waits_and_is_tried_again(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        $this->fakeApis();
        Http::fake([self::PD . '/documents/pd-1/download' => Http::response(['detail' => 'not ready'], 409)]);
        $application = $this->signedApplication(['agreement_provider' => 'pandadoc', 'ghl_document_id' => 'pd-1']);

        try {
            (new \App\Jobs\MerchantApplication\SendSignedConfirmation($application->id))->handle(app(\App\Services\MerchantApplication\AgreementCopyPdf::class));
            $this->fail('The job should throw so the queue tries again.');
        } catch (\App\Services\MerchantApplication\PandaDocException) {
        }

        \Illuminate\Support\Facades\Mail::assertNothingSent();
        $this->assertNull($application->fresh()->confirmation_sent_at);
    }

    public function test_amount_requested_is_saved_and_filled_in_the_document(): void
    {
        $this->fakePandaDoc();

        $this->post(route('apply.store'), $this->step1(['amount_requested' => '$50,000']))->assertRedirect();
        $application = Application::firstOrFail();

        $this->assertSame(50000, $application->amount_requested);
        Http::assertSent(fn(Request $r) => $r->url() === self::PD . '/documents'
            && ($r['fields']['Deal.Amount_Requested'] ?? null) === ['value' => '$50,000']);

        // Shown back when the applicant changes the details, and on the admin page
        $this->get(route('apply.show', [$application, 'edit' => 1]))->assertSee('value="50,000"', false);
    }

    public function test_a_wrong_amount_is_refused(): void
    {
        $this->fakePandaDoc();

        $this->post(route('apply.store'), $this->step1(['amount_requested' => '0']))->assertSessionHasErrors('amount_requested');
        $this->post(route('apply.store'), $this->step1(['amount_requested' => 'lots']))->assertSessionHasErrors('amount_requested');
        // Over $100 million
        $this->post(route('apply.store'), $this->step1(['amount_requested' => '100,000,001']))->assertSessionHasErrors('amount_requested');
        $this->assertSame(0, Application::count());
    }

    public function test_a_field_the_template_does_not_have_is_left_out(): void
    {
        // The template's fields: the amount field is not named there yet
        $this->fakePandaDoc();
        Http::fake([self::PD . '/templates/tpl-pd/details' => Http::response(['fields' => [
            ['name' => 'Person.FirstName', 'merge_field' => 'Person.FirstName'],
            ['name' => 'Text', 'merge_field' => null],
        ]])]);

        $this->post(route('apply.store'), $this->step1(['amount_requested' => '75000']))->assertRedirect();

        $this->assertSame(75000, Application::firstOrFail()->amount_requested);
        Http::assertSent(fn(Request $r) => $r->url() === self::PD . '/documents' && $r['fields'] === ['Person.FirstName' => ['value' => 'Sam']]);
    }

    public function test_once_the_template_names_the_amount_field_it_is_filled(): void
    {
        $this->fakePandaDoc();
        Http::fake([self::PD . '/templates/tpl-pd/details' => Http::response(['fields' => [
            ['name' => 'Deal.Amount_Requested', 'merge_field' => 'Deal.Amount_Requested'],
            ['name' => 'Organization.Address.City', 'merge_field' => 'Organization.Address.City'],
        ]])]);

        $this->post(route('apply.store'), $this->step1(['amount_requested' => '75000']))->assertRedirect();

        Http::assertSent(fn(Request $r) => $r->url() === self::PD . '/documents'
            && $r['fields'] === ['Organization.Address.City' => ['value' => 'Brooklyn'], 'Deal.Amount_Requested' => ['value' => '$75,000']]);
    }

    public function test_a_document_still_shown_as_draft_after_sending_is_not_sent_again(): void
    {
        // PandaDoc says "draft" for a moment after the send: no second send, no error on Step 2
        $this->fakePandaDoc(['document.draft', 'document.draft', 'document.draft', 'document.sent']);

        $this->post(route('apply.store'), $this->step1())->assertRedirect();
        $application = Application::firstOrFail();
        $this->travel(10)->seconds();
        $this->getJson(route('apply.status', $application))->assertJson(['error' => null, 'agreement_sent' => true]);
        $this->travel(10)->seconds();
        $this->getJson(route('apply.status', $application))->assertJson(['error' => null]);

        $this->assertCount(1, Http::recorded(fn(Request $r) => str_ends_with($r->url(), '/send')));
        $this->assertNull($application->fresh()->ghl_error);
        $this->get(route('apply.show', $application))->assertSee('data-state="emailed"', false);
    }

    public function test_a_send_refused_because_it_was_already_sent_is_not_an_error(): void
    {
        // Two checks at the same moment: the second send gets 409 "not a draft"
        $this->fakePandaDoc(['document.draft'], send: Http::response(['detail' => 'Document is not in draft status'], 409));

        $this->post(route('apply.store'), $this->step1())->assertRedirect();
        $application = Application::firstOrFail();

        $this->assertNull($application->ghl_error);
        $this->assertSame('https://app.pandadoc.com/document/v2?token=abc', $application->ghl_sign_url);
    }

    public function test_signed_as_soon_as_the_owner_signs_without_waiting_for_the_internal_signers(): void
    {
        Queue::fake();
        // The template also has internal signers (Admin, API): the document is not completed yet
        $this->fakePandaDoc(['document.draft', 'document.viewed'], recipients: [
            ['role' => 'Admin', 'recipient_type' => 'signer', 'has_completed' => false],
            ['role' => 'API', 'recipient_type' => 'signer', 'has_completed' => false],
            ['role' => 'Client', 'recipient_type' => 'signer', 'has_completed' => true, 'shared_link' => 'https://app.pandadoc.com/document/v2?token=abc'],
        ]);

        $this->post(route('apply.store'), $this->step1())->assertRedirect();
        $application = Application::firstOrFail();
        $this->travel(10)->seconds();

        $this->getJson(route('apply.status', $application))->assertJson(['signed' => true]);
        $this->assertSame('signed', $application->fresh()->status);
        // Step 3 (documents) opens now
        $this->assertSame(3, $application->fresh()->currentStep());
    }

    public function test_not_signed_while_only_an_internal_signer_has_signed(): void
    {
        $this->fakePandaDoc(['document.draft', 'document.viewed'], recipients: [
            ['role' => 'Admin', 'recipient_type' => 'signer', 'has_completed' => true],
            ['role' => 'Client', 'recipient_type' => 'signer', 'has_completed' => false, 'shared_link' => 'https://app.pandadoc.com/document/v2?token=abc'],
        ]);

        $this->post(route('apply.store'), $this->step1())->assertRedirect();
        $application = Application::firstOrFail();
        $this->travel(10)->seconds();

        $this->getJson(route('apply.status', $application))->assertJson(['signed' => false]);
    }

    public function test_the_city_comes_from_the_address_when_google_has_no_locality(): void
    {
        // Waddell, AZ: Google gives it only as a neighborhood
        $place = app(\App\Services\MerchantApplication\BusinessSearchService::class)->format($this->googlePlace([
            'formattedAddress' => '8200 N Sarival Ave, Waddell, AZ 85355, USA',
            'addressComponents' => [
                ['longText' => '8200', 'shortText' => '8200', 'types' => ['street_number']],
                ['longText' => 'North Sarival Avenue', 'shortText' => 'N Sarival Ave', 'types' => ['route']],
                ['longText' => 'Waddell', 'shortText' => 'Waddell', 'types' => ['neighborhood', 'political']],
                ['longText' => 'Arizona', 'shortText' => 'AZ', 'types' => ['administrative_area_level_1']],
                ['longText' => '85355', 'shortText' => '85355', 'types' => ['postal_code']],
                ['longText' => 'United States', 'shortText' => 'US', 'types' => ['country']],
            ],
        ]));
        $this->assertSame('Waddell', $place['city']);

        $this->fakePandaDoc();
        $this->post(route('apply.store'), $this->step1())->assertRedirect();

        $this->assertSame('Waddell', \App\Services\MerchantApplication\BusinessSearchService::cityFromAddress('8200 N Sarival Ave, Waddell, AZ 85355, USA'));
        $this->assertNull(\App\Services\MerchantApplication\BusinessSearchService::cityFromAddress('8200 N Sarival Ave, AZ 85355, USA'));

        // An application saved without a city still gets it in the document, from the address
        $application = Application::firstOrFail();
        $application->update(['city' => null, 'address' => '8200 N Sarival Ave, Waddell, AZ 85355, USA']);
        $this->assertSame(['value' => 'Waddell'], app(\App\Services\MerchantApplication\PandaDocService::class)->fields($application->fresh())['Organization.Address.City']);
    }

    public function test_the_signed_email_is_off_by_default(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        config(['merchant-application.signed_email' => false, 'merchant-application.pandadoc.webhook_key' => 'pd-hook-key']);
        $this->fakePandaDoc(['document.completed']);
        $application = $this->signedApplication(['signed_at' => null, 'status' => 'step1_done', 'ghl_document_id' => 'pd-1',
            'agreement_provider' => 'pandadoc', 'ghl_sign_url' => 'https://app.pandadoc.com/document/v2?token=abc']);

        $this->webhook([['event' => 'document_state_changed', 'data' => ['id' => 'pd-1']]])->assertNoContent();

        // Signed and on to the documents step; no signed email (no PDF), only the upload link
        $this->assertTrue($application->fresh()->isSigned());
        \Illuminate\Support\Facades\Mail::assertNotSent(\App\Mail\MerchantApplication\ApplicationSignedMail::class);
        Http::assertNotSent(fn(Request $r) => str_ends_with($r->url(), '/download'));
    }

    public function test_the_owner_gets_the_upload_link_by_email_as_soon_as_they_sign(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        config(['merchant-application.signed_email' => false, 'merchant-application.pandadoc.webhook_key' => 'pd-hook-key']);
        $this->fakePandaDoc(['document.viewed'], recipients: [
            ['role' => 'Admin', 'has_completed' => false],
            ['role' => 'Client', 'has_completed' => true, 'shared_link' => 'https://app.pandadoc.com/document/v2?token=abc'],
        ]);
        $application = $this->signedApplication(['signed_at' => null, 'status' => 'step1_done', 'ghl_document_id' => 'pd-1',
            'agreement_provider' => 'pandadoc', 'ghl_sign_url' => 'https://app.pandadoc.com/document/v2?token=abc']);

        // PandaDoc: the owner (Client) signed
        $this->webhook([['event' => 'recipient_completed', 'data' => ['id' => 'pd-1']]])->assertNoContent();

        $link = null;
        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\LeadSubmittedMail::class, function ($mail) use (&$link) {
            return $mail->hasTo('sam@example.com') && $mail->subjectLine === 'Upload your documents for Bella Notte Trattoria'
                && preg_match('~\[Upload your documents\]\((http[^)]+)\)~', $mail->bodyText, $m) && ($link = $m[1]);
        });
        $fresh = $application->fresh();
        $this->assertNotNull($fresh->upload_link_sent_at);
        // The merchant still chooses on the page: the link does not switch them to "later"
        $this->assertNull($fresh->documents_method);
        // The same link as "Finish later" would send, and it opens the application
        $this->assertSame($link, app(\App\Services\MerchantApplication\ApplicationService::class)->uploadLinkFor($fresh));

        // Once only
        (new \App\Jobs\MerchantApplication\SendUploadLinkAfterSigning($application->id))->handle(app(\App\Services\MerchantApplication\ApplicationService::class));
        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\LeadSubmittedMail::class, 1);
    }

    public function test_the_affiliate_is_in_cc_on_the_document(): void
    {
        \App\Models\Affiliate::create(['name' => 'Jane Doe Smith', 'slug' => 'janedoe', 'email' => 'jane@example.com']);
        $this->fakePandaDoc();

        $this->post(route('apply.store'), $this->step1(['affiliate' => 'janedoe']))->assertRedirect();

        Http::assertSent(fn(Request $r) => $r->url() === self::PD . '/documents' && $r['recipients'] === [
            ['email' => 'sam@example.com', 'first_name' => 'Sam', 'last_name' => 'Lee', 'role' => 'Client'],
            // No role: a CC, who gets the document and does not sign
            ['email' => 'jane@example.com', 'first_name' => 'Jane', 'last_name' => 'Doe Smith'],
        ]);
    }

    public function test_no_cc_for_a_direct_application_or_an_affiliate_without_email(): void
    {
        \App\Models\Affiliate::create(['name' => 'No Mail', 'slug' => 'nomail', 'email' => null]);
        $this->fakePandaDoc();

        $this->post(route('apply.store'), $this->step1(['affiliate' => 'nomail']))->assertRedirect();

        Http::assertSent(fn(Request $r) => $r->url() === self::PD . '/documents' && count($r['recipients']) === 1);
    }

    public function test_up_to_100_million_can_be_requested(): void
    {
        config(['merchant-application.pandadoc.amount_field' => 'Deal.Amount_Requested']);
        $this->fakePandaDoc();

        $this->post(route('apply.store'), $this->step1(['amount_requested' => '$100,000,000']))->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(100000000, Application::firstOrFail()->amount_requested);
        Http::assertSent(fn(Request $r) => $r->url() === self::PD . '/documents'
            && ($r['fields']['Deal.Amount_Requested'] ?? null) === ['value' => '$100,000,000']);
    }
}
