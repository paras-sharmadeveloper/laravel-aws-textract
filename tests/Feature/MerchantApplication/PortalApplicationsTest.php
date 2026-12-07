<?php

namespace Tests\Feature\MerchantApplication;

use App\Jobs\PrepareUploadsJob;
use App\Models\Affiliate;
use App\Models\AffiliatePortal\PortalAccount;
use App\Models\MerchantApplication\Application;
use App\Providers\AffiliatePortalServiceProvider;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

class PortalApplicationsTest extends ApplicationTestCase
{
    private function account(string $slug = 'janedoe'): PortalAccount
    {
        $affiliate = Affiliate::create(['name' => 'Jane Doe', 'slug' => $slug, 'email' => "{$slug}@example.com"]);

        return PortalAccount::create(['affiliate_id' => $affiliate->id, 'username' => $slug, 'password' => 'Secret-Pass-1']);
    }

    private function signIn(PortalAccount $account): void
    {
        $this->actingAs($account, AffiliatePortalServiceProvider::GUARD);
    }

    public function test_sign_in_pages_render(): void
    {
        $this->get(route('portal.login'))->assertOk()->assertSee('Sign in to the Affiliate Portal')->assertSee('Forgot password?');
        $this->get(route('portal.password.request'))->assertOk()->assertSee('Email me a reset link');
        $this->get(route('portal.password.reset', str_repeat('a', 64)))->assertOk()->assertSee('This link has expired');
    }

    public function test_sign_in_lands_on_a_working_page(): void
    {
        $this->account();

        $this->post(route('portal.login.attempt'), ['login' => 'janedoe', 'password' => 'Secret-Pass-1'])
            ->assertRedirect(route('portal.deals.index'));

        $this->get(route('portal.deals.index'))->assertOk()->assertSee('Open my applications')
            ->assertSee(route('portal.applications.index'));
    }

    public function test_list_shows_only_the_affiliates_own_applications(): void
    {
        $account = $this->account();
        $other = $this->account('other');
        $this->signedApplication(['business_name' => 'Bella Notte Trattoria', 'affiliate_id' => $account->affiliate_id]);
        $this->signedApplication(['business_name' => 'Waiting Diner', 'affiliate_id' => $account->affiliate_id, 'status' => 'step1_done', 'signed_at' => null]);
        $this->signedApplication(['business_name' => 'Someone Elses Bar', 'affiliate_id' => $other->affiliate_id]);
        $this->signIn($account);

        $this->get(route('portal.applications.index'))
            ->assertOk()
            ->assertSee('Bella Notte Trattoria')->assertSee('Documents needed')->assertSee('0 of 7')
            ->assertSee('Waiting Diner')->assertSee('Waiting for the owner to sign')
            ->assertDontSee('Someone Elses Bar')
            ->assertSee(url('janedoe'))
            ->assertSee('Upload documents');

        $this->get(route('portal.applications.index', ['show' => 'documents']))
            ->assertSee('Bella Notte Trattoria')->assertDontSee('Waiting Diner');
    }

    public function test_needs_portal_sign_in(): void
    {
        $this->get(route('portal.applications.index'))->assertRedirect(route('portal.login'));
        $this->postJson(route('portal.applications.presign', $this->signedApplication()))->assertUnauthorized();
    }

    public function test_another_affiliates_application_is_not_found(): void
    {
        $other = $this->account('other');
        $application = $this->signedApplication(['affiliate_id' => $other->affiliate_id]);
        $this->signIn($this->account());

        $this->get(route('portal.applications.documents', $application))->assertNotFound();
        $this->postJson(route('portal.applications.files.store', $application), ['field' => 'driving_license', 'key' => 'x', 'name' => 'a.pdf'])->assertNotFound();
        $this->postJson(route('portal.applications.submit', $application))->assertNotFound();
    }

    public function test_upload_page_uses_the_portal_endpoints(): void
    {
        $account = $this->account();
        $application = $this->signedApplication(['affiliate_id' => $account->affiliate_id]);
        $this->signIn($account);

        $this->get(route('portal.applications.documents', $application))
            ->assertOk()
            ->assertSee('Required documents')
            ->assertSee('data-presign-url="' . route('portal.applications.presign', $application) . '"', false)
            ->assertSee('data-submit-url="' . route('portal.applications.submit', $application) . '"', false)
            ->assertSee('Email the owner a secure link')
            ->assertSee('Submit documents')
            ->assertDontSee(route('apply.later', $application));
    }

    public function test_affiliate_uploads_for_the_merchant_and_submits(): void
    {
        Storage::fake('s3');
        Queue::fake();
        $account = $this->account();
        $application = $this->signedApplication(['affiliate_id' => $account->affiliate_id, 'new_location' => true]);
        $this->signIn($account);

        foreach (['driving_license' => 'id.pdf', 'projections' => 'plan.xlsx'] as $field => $name) {
            $key = "incoming/apply/{$application->public_id}/{$field}." . pathinfo($name, PATHINFO_EXTENSION);
            Storage::disk('s3')->put($key, 'x');
            $this->postJson(route('portal.applications.files.store', $application), ['field' => $field, 'key' => $key, 'name' => $name])
                ->assertCreated();
        }

        $this->assertSame(['affiliate'], $application->files()->pluck('uploaded_by')->unique()->values()->all());

        $this->postJson(route('portal.applications.submit', $application))
            ->assertOk()->assertJson(['redirect' => route('portal.applications.index')]);

        $this->assertSame('complete', $application->fresh()->status);
        Queue::assertPushed(PrepareUploadsJob::class);

        $this->get(route('portal.applications.index'))->assertSee('was submitted')->assertSee('Submitted');
        $this->get(route('portal.applications.documents', $application))
            ->assertRedirect(route('portal.applications.index'))->assertSessionHas('error');
    }

    public function test_affiliate_can_email_the_owner_a_link(): void
    {
        Mail::fake();
        $account = $this->account();
        $application = $this->signedApplication(['affiliate_id' => $account->affiliate_id]);
        $this->signIn($account);

        $this->from(route('portal.applications.documents', $application))
            ->post(route('portal.applications.send-link', $application))
            ->assertRedirect(route('portal.applications.documents', $application))
            ->assertSessionHas('success');

        $this->assertSame('documents_pending', $application->fresh()->status);
    }
}
