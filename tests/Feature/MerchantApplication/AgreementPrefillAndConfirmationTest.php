<?php

namespace Tests\Feature\MerchantApplication;

use App\Mail\MerchantApplication\ApplicationSignedMail;
use App\Models\Affiliate;
use App\Models\MerchantApplication\Application;
use App\Services\MerchantApplication\ApplicationService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

/**
 * The agreement comes out filled in (Step 1 goes onto the GHL contact's custom fields, which the
 * template's merge tags read) and, once signed, the applicant is emailed a PDF copy.
 */
class AgreementPrefillAndConfirmationTest extends ApplicationTestCase
{
    private function fakeWithCustomFields(array $ghl = []): void
    {
        $this->fakeApis(ghl: $ghl);
        Http::fake([self::GHL . '/locations/*/customFields*' => Http::response(['customFields' => [
            ['id' => 'f-type', 'fieldKey' => 'contact.establishment_type'],
            ['id' => 'f-loc', 'fieldKey' => 'contact.locations'],
            ['id' => 'f-rep', 'fieldKey' => 'contact.dps_representative'],
            ['id' => 'f-date', 'fieldKey' => 'contact.application_date'],
            ['id' => 'f-dba', 'fieldKey' => 'contact.dba'],
        ]])]);
    }

    public function test_step_one_fills_the_contact_custom_fields_the_agreement_reads(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 8)->setTime(15, 0));
        Affiliate::create(['name' => 'Jane Doe', 'slug' => 'janedoe', 'email' => 'jane@example.com']);
        $this->fakeWithCustomFields();

        $this->post(route('apply.store'), $this->step1(['affiliate' => 'janedoe', 'locations' => 2]))->assertSessionHasNoErrors();

        $upsert = Http::recorded(fn(Request $r) => str_ends_with($r->url(), '/contacts/upsert'))->sole()[0];
        $fields = collect($upsert['customFields'])->pluck('field_value', 'id')->all();
        $this->assertSame([
            'f-dba' => 'Bella Notte Trattoria', 'f-type' => 'Casual / Sit-down', 'f-loc' => '2',
            'f-rep' => 'Jane Doe', 'f-date' => 'Dec 8, 2026',
        ], $fields);
        $this->assertSame('Bella Notte Trattoria', $upsert['companyName']);
    }

    public function test_the_contact_is_still_saved_when_custom_fields_cannot_be_read(): void
    {
        $this->fakeApis();
        Http::fake([self::GHL . '/locations/*/customFields*' => Http::response(['message' => 'no'], 401)]);

        $this->post(route('apply.store'), $this->step1())->assertSessionHasNoErrors();

        $upsert = Http::recorded(fn(Request $r) => str_ends_with($r->url(), '/contacts/upsert'))->sole()[0];
        $this->assertArrayNotHasKey('customFields', $upsert->data());
        $this->assertNotNull(Application::sole()->agreement_sent_at);
    }

    public function test_signing_emails_the_applicant_a_pdf_copy_once(): void
    {
        Mail::fake();
        $this->fakeApis();
        $this->post(route('apply.store'), $this->step1());
        $application = Application::sole();

        $this->fakeApis(ghl: ['documents' => Http::response(['documents' => [$this->ghlDocument(signed: true)]])]);
        $this->travel(10)->seconds();
        $this->getJson(route('apply.status', $application))->assertJson(['signed' => true]);

        Mail::assertSent(ApplicationSignedMail::class, function (ApplicationSignedMail $mail) {
            $attachment = $mail->attachments()[0];

            return $mail->hasTo('sam@example.com')
                && str_contains($mail->bodyText, 'Bella Notte Trattoria')
                && str_starts_with($mail->pdf, '%PDF')
                && $attachment->as === 'DPS-Agreement-Confirmation-bella-notte-trattoria.pdf';
        });
        $this->assertNotNull($application->fresh()->confirmation_sent_at);

        // Checking again sends nothing more
        app(ApplicationService::class)->refreshSignature($application->fresh(), force: true);
        (new \App\Jobs\MerchantApplication\SendSignedConfirmation($application->id))->handle(app(\App\Services\MerchantApplication\AgreementCopyPdf::class));
        Mail::assertSent(ApplicationSignedMail::class, 1);
    }

    public function test_a_mail_failure_never_blocks_the_signature(): void
    {
        $this->fakeApis();
        $this->post(route('apply.store'), $this->step1());
        $application = Application::sole();

        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1, 'mail.mailers.smtp.timeout' => 1]);
        $this->fakeApis(ghl: ['documents' => Http::response(['documents' => [$this->ghlDocument(signed: true)]])]);
        $this->travel(10)->seconds();

        $this->getJson(route('apply.status', $application))->assertOk()->assertJson(['signed' => true, 'step' => 3]);
        $this->assertNull($application->fresh()->confirmation_sent_at);
    }
}
