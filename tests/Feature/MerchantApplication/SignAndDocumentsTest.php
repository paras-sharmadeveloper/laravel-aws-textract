<?php

namespace Tests\Feature\MerchantApplication;

use App\Jobs\PrepareUploadsJob;
use App\Mail\LeadSubmittedMail;
use App\Models\Lead;
use App\Models\MerchantApplication\Application;
use App\Services\MerchantApplication\ApplicationService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

class SignAndDocumentsTest extends ApplicationTestCase
{
    private function unsignedApplication(): Application
    {
        $this->fakeApis();
        $this->post(route('apply.store'), $this->step1());

        return Application::sole();
    }

    public function test_polling_opens_step_three_once_ghl_says_signed(): void
    {
        $application = $this->unsignedApplication();
        $this->getJson(route('apply.status', $application))->assertJson(['signed' => false, 'step' => 2]);

        $this->fakeApis(ghl: ['documents' => Http::response(['documents' => [$this->ghlDocument(signed: true)]])]);
        $this->travel(10)->seconds();

        $this->getJson(route('apply.status', $application))->assertJson(['signed' => true, 'step' => 3, 'status' => 'signed']);
        $this->assertNotNull($application->fresh()->signed_at);
    }

    public function test_webhook_confirms_the_signature_with_ghl(): void
    {
        $application = $this->unsignedApplication();
        $this->fakeApis(ghl: ['documents' => Http::response(['documents' => [$this->ghlDocument(signed: true)]])]);

        $this->postJson(route('apply.webhook'), ['contact_id' => 'contact-new'], ['X-Webhook-Secret' => 'hook-secret'])->assertNoContent();

        $this->assertSame('signed', $application->fresh()->status);
    }

    public function test_webhook_payload_alone_never_marks_signed(): void
    {
        $application = $this->unsignedApplication();

        // GHL still reports the document as unsigned
        $this->postJson(route('apply.webhook'), ['document_id' => 'doc-1', 'status' => 'completed'], ['X-Webhook-Secret' => 'hook-secret'])->assertNoContent();

        $this->assertNull($application->fresh()->signed_at);
    }

    public function test_webhook_needs_the_secret(): void
    {
        $this->postJson(route('apply.webhook'), ['contact_id' => 'contact-new'])->assertUnauthorized();
        $this->postJson(route('apply.webhook'), ['contact_id' => 'contact-new'], ['X-Webhook-Secret' => 'wrong'])->assertUnauthorized();
    }

    public function test_documents_are_locked_until_signed(): void
    {
        $application = $this->unsignedApplication();

        $this->postJson(route('apply.presign', $application), ['field' => 'driving_license', 'name' => 'id.pdf', 'size' => 100])
            ->assertUnprocessable();
        $this->postJson(route('apply.later', $application))->assertUnprocessable();
    }

    public function test_presign_rejects_large_and_wrong_files(): void
    {
        $application = $this->signedApplication();

        $this->postJson(route('apply.presign', $application), ['field' => 'statement_bank', 'name' => 'big.pdf', 'size' => 11 * 1024 * 1024])
            ->assertUnprocessable()->assertJsonPath('errors.size.0', 'Too large · max 10MB');
        $this->postJson(route('apply.presign', $application), ['field' => 'statement_bank', 'name' => 'virus.exe', 'size' => 100])
            ->assertUnprocessable()->assertJsonValidationErrors('name');
    }

    public function test_files_must_be_in_this_applications_folder_and_finished_uploading(): void
    {
        Storage::fake('s3');
        $application = $this->signedApplication();
        $other = $this->signedApplication();
        $this->withSession(['merchant_applications' => [$application->public_id]]);

        Storage::disk('s3')->put("incoming/apply/{$other->public_id}/a.pdf", 'x');

        $this->postJson(route('apply.files.store', $application), ['field' => 'driving_license', 'key' => "incoming/apply/{$other->public_id}/a.pdf", 'name' => 'id.pdf'])
            ->assertUnprocessable();
        $this->postJson(route('apply.files.store', $application), ['field' => 'driving_license', 'key' => "incoming/apply/{$application->public_id}/missing.pdf", 'name' => 'id.pdf'])
            ->assertUnprocessable();
        $this->assertSame(0, $application->files()->count());
    }

    public function test_upload_track_progress_and_submit_into_the_existing_pipeline(): void
    {
        Storage::fake('s3');
        Queue::fake();
        $application = $this->signedApplication();

        $this->upload($application, 'driving_license', 'id.pdf');
        $this->upload($application, 'statement_bank', 'jan.pdf');
        $this->upload($application, 'statement_bank', 'feb.pdf');
        $this->upload($application, 'statement_bank', 'mar.pdf');
        $this->upload($application, 'statement_ccp', 'jan.pdf');
        $progress = $this->upload($application, 'statement_ccp', 'feb.pdf')->json('progress');

        $this->assertFalse($progress['complete']);
        $this->assertSame(['uploaded' => 2, 'needed' => 3], array_intersect_key($progress['sections']['statement_ccp'], ['uploaded' => 0, 'needed' => 0]));

        $this->postJson(route('apply.submit', $application))->assertUnprocessable();

        $this->assertTrue($this->upload($application, 'statement_ccp', 'mar.pdf')->json('progress.complete'));
        $this->postJson(route('apply.submit', $application))->assertOk();

        $application->refresh();
        $lead = Lead::sole();
        $this->assertSame('complete', $application->status);
        $this->assertSame($lead->id, $application->lead_id);
        $this->assertSame('Sam Lee', $lead->owner_name);
        $this->assertCount(3, $lead->payload['intake']['files']['statement_bank']);
        $this->assertStringStartsWith("incoming/apply/{$application->public_id}/", $lead->payload['intake']['files']['driving_license'][0]['key']);
        Queue::assertPushed(PrepareUploadsJob::class);

        // Nothing changes after submitting
        $this->postJson(route('apply.submit', $application))->assertUnprocessable();
    }

    public function test_new_location_needs_projections_instead_of_statements(): void
    {
        Storage::fake('s3');
        Queue::fake();
        $application = $this->signedApplication();

        $sections = $this->postJson(route('apply.new-location', $application), ['new_location' => true])->assertOk()->json('progress.sections');
        $this->assertSame(['driving_license', 'projections'], array_keys($sections));

        $this->upload($application, 'driving_license', 'id.pdf');
        $this->upload($application, 'projections', 'plan.xlsx');
        $this->postJson(route('apply.submit', $application))->assertOk();

        $this->assertTrue(Lead::sole()->new_location);
    }

    public function test_single_file_sections_keep_the_newest_file(): void
    {
        Storage::fake('s3');
        $application = $this->signedApplication();

        $this->upload($application, 'driving_license', 'old.pdf');
        $this->upload($application, 'driving_license', 'new.pdf');

        $this->assertSame(['new.pdf'], $application->files()->pluck('original_name')->all());
    }

    public function test_finish_later_emails_an_expiring_link_that_reopens_the_application(): void
    {
        Mail::fake();
        $application = $this->signedApplication();

        $this->post(route('apply.later', $application))->assertRedirect(route('apply.show', $application))->assertSessionHas('success');

        $application->refresh();
        $this->assertSame('documents_pending', $application->status);
        $this->assertSame('later', $application->documents_method);
        $this->assertSame(7, (int) round(now()->diffInDays($application->upload_token_expires_at)));

        $url = null;
        Mail::assertSent(LeadSubmittedMail::class, function (LeadSubmittedMail $mail) use (&$url) {
            preg_match('#https?://\S+/apply/link/([A-Za-z0-9]{40})#', $mail->bodyText, $m);
            $url = $m[0] ?? null;

            return $mail->hasTo('sam@example.com') && isset($m[1]);
        });

        // Only the hash is stored
        $token = basename($url);
        $this->assertSame(hash('sha256', $token), $application->upload_token);

        // A different browser opens it with the link
        $this->flushSession();
        $this->get($url)->assertRedirect(route('apply.show', $application))->assertSessionHas('merchant_applications', [$application->public_id]);

        $this->travel(8)->days();
        $this->assertNull(ApplicationService::findByUploadToken($token));
    }

    private function upload(Application $application, string $field, string $name)
    {
        $key = "incoming/apply/{$application->public_id}/" . uniqid() . '.' . pathinfo($name, PATHINFO_EXTENSION);
        Storage::disk('s3')->put($key, str_repeat('x', 2048));

        return $this->postJson(route('apply.files.store', $application), ['field' => $field, 'key' => $key, 'name' => $name])->assertCreated();
    }
}
