<?php

namespace Tests\Feature\MerchantApplication;

use App\Models\Affiliate;
use App\Models\MerchantApplication\Application;
use Illuminate\Support\Facades\Http;

class SignPageTest extends ApplicationTestCase
{
    private function started(array $ghl = []): Application
    {
        Affiliate::create(['name' => 'Jane Doe', 'slug' => 'janedoe', 'email' => 'jane@example.com']);
        $this->fakeApis(ghl: $ghl);
        $this->post(route('apply.store'), $this->step1(['affiliate' => 'janedoe']));

        return Application::sole();
    }

    public function test_agreement_preview_is_hidden_for_now(): void
    {
        $application = $this->started();

        $this->get(route('apply.show', $application))
            ->assertOk()
            ->assertSee('href="https://link.example.com/documents/doc-1"', false)
            ->assertDontSee('Agreement preview')
            ->assertDontSee('Owner / guarantor information');
    }

    public function test_sign_page_shows_the_filled_agreement_and_the_signing_link(): void
    {
        config(['merchant-application.agreement_preview' => true]);
        $application = $this->started();

        $this->get(route('apply.show', $application))
            ->assertOk()
            ->assertSee('Review &amp; sign', false)
            ->assertSee('data-state="ready"', false)
            ->assertSee('href="https://link.example.com/documents/doc-1"', false)
            ->assertSee('Bella Notte Trattoria')
            ->assertSee('+1 (646) 555-0199')
            ->assertSee('Jane Doe')
            ->assertSee('Referred by', false)
            ->assertSee('noindex', false);
    }

    public function test_sign_page_shows_try_again_when_ghl_failed(): void
    {
        $application = $this->started(['send' => Http::response(['message' => 'bad'], 500)]);

        $this->get(route('apply.show', $application))
            ->assertOk()
            ->assertSee('data-state="error"', false)
            ->assertSee("We couldn't prepare your agreement just now.", false);

        // Without JavaScript the button posts and comes back to the page
        $this->fakeApis();
        $this->post(route('apply.agreement', $application))->assertRedirect(route('apply.show', $application));
        $this->assertSame('doc-1', $application->fresh()->ghl_document_id);
    }

    public function test_change_details_reopens_step_one_with_the_saved_values(): void
    {
        $application = $this->started();

        $this->get(route('apply.show', [$application, 'edit' => 1]))
            ->assertOk()
            ->assertSee('name="_method" value="PUT"', false)
            ->assertSee('action="' . route('apply.update', $application) . '"', false)
            ->assertSee('value="sam@example.com"', false)
            ->assertSee('Keep them and go back to the agreement');
    }

    public function test_signed_application_opens_step_three_and_cannot_be_edited(): void
    {
        $application = $this->signedApplication();

        $this->get(route('apply.show', [$application, 'edit' => 1]))->assertOk()->assertDontSee('name="_method" value="PUT"', false);
        $this->put(route('apply.update', $application), $this->step1())->assertSessionHasErrors('business');
    }

    public function test_another_browser_sees_the_locked_page_without_details(): void
    {
        $application = $this->started();
        $this->flushSession();

        $this->get(route('apply.show', $application))
            ->assertForbidden()
            ->assertSee('Open your application from your email')
            ->assertDontSee('Bella Notte')
            ->assertDontSee('sam@example.com');
    }

    public function test_wrong_or_expired_link_shows_the_expired_page(): void
    {
        $this->get(route('apply.link', str_repeat('a', 40)))->assertStatus(410)->assertSee('This link has expired');
    }
}
