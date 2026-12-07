<?php

namespace Tests\Feature\MerchantApplication;

use App\Jobs\PrepareUploadsJob;
use App\Models\Affiliate;
use App\Models\MerchantApplication\Application;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

class AdminApplicationsTest extends ApplicationTestCase
{
    private function admin(): User
    {
        return User::create(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'Test-Pass-123', 'role_id' => Role::admin()->id]);
    }

    private function viewer(): User
    {
        $role = Role::create(['name' => 'Viewer', 'permissions' => ['leads.view']]);

        return User::create(['name' => 'Viewer', 'email' => 'viewer@example.com', 'password' => 'Test-Pass-123', 'role_id' => $role->id]);
    }

    public function test_list_shows_applications_in_progress_and_hides_submitted_by_default(): void
    {
        $affiliate = Affiliate::create(['name' => 'Jhon Rocha', 'slug' => 'jhonrocha', 'email' => 'jhon@example.com']);
        $this->signedApplication(['business_name' => 'Bella Notte Trattoria', 'affiliate_id' => $affiliate->id]);
        $this->signedApplication(['business_name' => 'Waiting Diner', 'status' => 'step1_done', 'signed_at' => null]);
        $this->signedApplication(['business_name' => 'Done Cafe', 'status' => 'complete']);

        $this->actingAs($this->admin())->get(route('admin.applications.index'))
            ->assertOk()
            ->assertSee('Bella Notte Trattoria')->assertSee('Jhon Rocha')->assertSee('Signed, no documents')
            ->assertSee('Waiting Diner')->assertSee('Waiting to sign')
            ->assertDontSee('Done Cafe');

        $this->get(route('admin.applications.index', ['status' => 'complete']))
            ->assertSee('Done Cafe')->assertDontSee('Waiting Diner');

        $this->get(route('admin.applications.index', ['q' => 'bella']))
            ->assertSee('Bella Notte Trattoria')->assertDontSee('Waiting Diner');

        $this->get(route('admin.leads.index'))->assertSee(route('admin.applications.index'));
    }

    public function test_needs_sign_in_and_leads_permission(): void
    {
        $application = $this->signedApplication();

        $this->get(route('admin.applications.index'))->assertRedirect(route('admin.login'));

        $role = Role::create(['name' => 'Affiliates only', 'permissions' => ['affiliates.manage']]);
        $user = User::create(['name' => 'X', 'email' => 'x@example.com', 'password' => 'Test-Pass-123', 'role_id' => $role->id]);
        $this->actingAs($user)->get(route('admin.applications.show', $application))->assertForbidden();
    }

    public function test_viewer_sees_details_but_cannot_change_anything(): void
    {
        $application = $this->signedApplication();

        $this->actingAs($this->viewer())->get(route('admin.applications.show', $application))
            ->assertOk()->assertSee('Bella Notte Trattoria')->assertSee('0 of 3')
            ->assertDontSee('Upload for the merchant')->assertDontSee('Email a new upload link');

        $this->post(route('admin.applications.send-link', $application))->assertForbidden();
        $this->post(route('admin.applications.submit', $application))->assertForbidden();
    }

    public function test_admin_uploads_for_the_merchant_and_submits(): void
    {
        Storage::fake('s3');
        Queue::fake();
        $application = $this->signedApplication(['new_location' => true]);
        $this->actingAs($this->admin());

        $this->from(route('admin.applications.show', $application))
            ->post(route('admin.applications.upload', $application), [
                'field' => 'driving_license',
                'files' => [UploadedFile::fake()->create('license.exe', 10)],
            ])->assertSessionHas('error');
        $this->assertSame(0, $application->files()->count());

        foreach (['driving_license' => 'license.pdf', 'projections' => 'plan.xlsx'] as $field => $name) {
            $this->post(route('admin.applications.upload', $application), [
                'field' => $field,
                'files' => [UploadedFile::fake()->create($name, 20)],
            ])->assertSessionHas('success');
        }

        $file = $application->files()->where('field', 'projections')->first();
        $this->assertSame('admin', $file->uploaded_by);
        $this->assertStringStartsWith("incoming/apply/{$application->public_id}/", $file->s3_key);
        Storage::disk('s3')->assertExists($file->s3_key);

        $response = $this->post(route('admin.applications.submit', $application));

        $application->refresh();
        $this->assertSame('complete', $application->status);
        $response->assertRedirect(route('admin.leads.show', $application->lead_id));
        Queue::assertPushed(PrepareUploadsJob::class);
    }

    public function test_submit_without_required_documents_shows_the_error(): void
    {
        $application = $this->signedApplication();

        $this->actingAs($this->admin())->from(route('admin.applications.show', $application))
            ->post(route('admin.applications.submit', $application))
            ->assertRedirect(route('admin.applications.show', $application))
            ->assertSessionHasErrors('documents');

        $this->assertSame('signed', $application->fresh()->status);
    }

    public function test_send_link_only_while_waiting_for_documents(): void
    {
        Mail::fake();
        $unsigned = $this->signedApplication(['status' => 'step1_done', 'signed_at' => null]);

        $this->actingAs($this->admin())->from(route('admin.applications.show', $unsigned))
            ->post(route('admin.applications.send-link', $unsigned))
            ->assertSessionHas('error', 'This application is not waiting for documents.');

        $application = $this->signedApplication();
        $this->post(route('admin.applications.send-link', $application))->assertSessionHas('success');

        $application->refresh();
        $this->assertSame('documents_pending', $application->status);
        $this->assertNotNull($application->upload_token);
    }

    public function test_file_link_only_opens_files_of_that_application(): void
    {
        Storage::fake('s3');
        $one = $this->signedApplication();
        $two = $this->signedApplication();
        $file = $two->files()->create(['field' => 'driving_license', 's3_key' => 'incoming/apply/x/id.pdf', 'original_name' => 'id.pdf', 'size' => 10]);

        $this->actingAs($this->viewer())->get(route('admin.applications.file', [$one, $file->id]))->assertNotFound();
    }
}
