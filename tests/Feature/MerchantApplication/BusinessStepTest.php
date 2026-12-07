<?php

namespace Tests\Feature\MerchantApplication;

use App\Models\Affiliate;
use App\Models\MerchantApplication\Application;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

class BusinessStepTest extends ApplicationTestCase
{
    public function test_search_keeps_only_us_hospitality_places_and_never_exposes_the_key(): void
    {
        $canadian = $this->googlePlace(['id' => 'ChIJ_canada_cafe_00001', 'addressComponents' => [['longText' => 'Canada', 'shortText' => 'CA', 'types' => ['country']]]]);
        $gym = $this->googlePlace(['id' => 'ChIJ_brooklyn_gym_0001', 'types' => ['gym', 'point_of_interest']]);
        $bars = collect(range(1, 6))->map(fn($i) => $this->googlePlace(['id' => "ChIJ_bar_number_00000{$i}", 'types' => ['bar']]))->all();

        Http::fake(['places.googleapis.com/*' => Http::response(['places' => [$canadian, $gym, $this->googlePlace(), ...$bars]])]);

        $response = $this->getJson(route('apply.search', ['q' => 'bella notte']))->assertOk();

        $results = $response->json('results');
        $this->assertCount(5, $results);
        $this->assertSame(self::PLACE_ID, $results[0]['place_id']);
        $this->assertSame(['place_id', 'name', 'address', 'rating', 'type_label'], array_keys($results[0]));
        $this->assertStringNotContainsString('test-places-key', $response->getContent());

        Http::assertSent(fn(Request $r) => $r->hasHeader('X-Goog-Api-Key', 'test-places-key') && $r['regionCode'] === 'US');
    }

    public function test_search_reports_an_error_when_google_fails(): void
    {
        Http::fake(['places.googleapis.com/*' => Http::response('boom', 500)]);

        $this->getJson(route('apply.search', ['q' => 'bella notte']))->assertStatus(503)->assertJsonStructure(['message']);
    }

    public function test_step_one_saves_the_application_creates_the_contact_and_sends_the_agreement(): void
    {
        $affiliate = Affiliate::create(['name' => 'Jane Doe', 'slug' => 'janedoe', 'email' => 'jane@example.com']);
        $this->fakeApis();

        // A rating or name from the browser is ignored: both come from Google
        $response = $this->post(route('apply.store'), $this->step1(['affiliate' => 'janedoe', 'google_rating' => 5, 'business_name' => 'Fake']));

        $application = Application::sole();
        $response->assertRedirect(route('apply.show', $application));
        $response->assertSessionHas('merchant_applications', [$application->public_id]);

        $this->assertSame('step1_done', $application->status);
        $this->assertSame($affiliate->id, $application->affiliate_id);
        $this->assertSame('Bella Notte Trattoria', $application->business_name);
        $this->assertSame(4.6, $application->google_rating);
        $this->assertSame(['Brooklyn', 'NY', '11201', '12 Court Street'], [$application->city, $application->state, $application->postal_code, $application->street]);
        $this->assertSame('sam@example.com', $application->owner_email);
        $this->assertSame('6465550199', $application->owner_phone);
        $this->assertSame('contact-new', $application->ghl_contact_id);
        $this->assertTrue($application->ghl_contact_created);
        $this->assertSame('doc-1', $application->ghl_document_id);
        $this->assertSame('https://link.example.com/documents/doc-1', $application->ghl_sign_url);
        $this->assertNull($application->ghl_error);
        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $application->public_id);

        Http::assertSent(fn(Request $r) => str_ends_with($r->url(), '/contacts/upsert')
            && $r['phone'] === '+16465550199' && $r['companyName'] === 'Bella Notte Trattoria' && $r['postalCode'] === '11201');
        Http::assertSent(fn(Request $r) => str_ends_with($r->url(), '/proposals/templates/send')
            && $r['contactId'] === 'contact-new' && $r['templateId'] === 'tpl-1' && $r['userId'] === 'user-1');
    }

    public function test_rating_below_minimum_blocks(): void
    {
        $this->fakeApis(['rating' => 3.8]);

        $this->post(route('apply.store'), $this->step1())->assertSessionHasErrors('business');
        $this->assertSame(0, Application::count());
    }

    public function test_missing_rating_blocks(): void
    {
        $place = $this->googlePlace();
        unset($place['rating']);
        Http::fake(['places.googleapis.com/*' => Http::response($place)]);

        $this->post(route('apply.store'), $this->step1())->assertSessionHasErrors('business');
        $this->assertSame(0, Application::count());
    }

    public function test_ineligible_establishment_type_blocks(): void
    {
        $this->fakeApis();

        $this->post(route('apply.store'), $this->step1(['establishment_type' => 'Other']))->assertSessionHasErrors('establishment_type');
        $this->post(route('apply.store'), $this->step1(['establishment_type' => 'Hair salon']))->assertSessionHasErrors('establishment_type');
        $this->assertSame(0, Application::count());
    }

    public function test_non_hospitality_or_non_us_place_blocks(): void
    {
        $this->fakeApis(['types' => ['gym']]);
        $this->post(route('apply.store'), $this->step1())->assertSessionHasErrors('business');

        $this->fakeApis(['id' => 'ChIJ_toronto_cafe_00001', 'addressComponents' => [['longText' => 'Canada', 'shortText' => 'CA', 'types' => ['country']]]]);
        $this->post(route('apply.store'), $this->step1(['place_id' => 'ChIJ_toronto_cafe_00001']))->assertSessionHasErrors('business');

        $this->assertSame(0, Application::count());
    }

    public function test_owner_fields_are_validated(): void
    {
        $this->fakeApis();

        $this->post(route('apply.store'), $this->step1(['owner_email' => 'not-an-email', 'owner_phone' => '555-01', 'owner_first_name' => '']))
            ->assertSessionHasErrors(['owner_email', 'owner_phone', 'owner_first_name']);
        $this->assertSame(0, Application::count());
    }

    public function test_contact_with_an_open_opportunity_blocks(): void
    {
        $this->fakeApis(ghl: ['duplicate' => ['id' => 'contact-old'], 'opportunities' => [['id' => 'opp-1', 'status' => 'open']]]);

        $this->post(route('apply.store'), $this->step1())->assertSessionHasErrors('owner_email');
        $this->assertSame(0, Application::count());
        Http::assertNotSent(fn(Request $r) => str_ends_with($r->url(), '/contacts/upsert'));
    }

    public function test_existing_contact_without_an_open_opportunity_can_apply(): void
    {
        $this->fakeApis(ghl: [
            'duplicate' => ['id' => 'contact-old'],
            'upsert' => Http::response(['new' => false, 'contact' => ['id' => 'contact-old']]),
        ]);

        $this->post(route('apply.store'), $this->step1())->assertSessionHasNoErrors();
        $this->assertFalse(Application::sole()->ghl_contact_created);
    }

    public function test_pipeline_check_fails_closed_when_ghl_is_down(): void
    {
        Http::fake([
            'places.googleapis.com/*' => Http::response($this->googlePlace()),
            self::GHL . '/*' => Http::response('down', 503),
        ]);

        $this->post(route('apply.store'), $this->step1())->assertSessionHasErrors('owner_email');
        $this->assertSame(0, Application::count());
    }

    public function test_agreement_failure_is_saved_and_can_be_retried(): void
    {
        $this->fakeApis(ghl: ['send' => Http::response(['message' => 'bad'], 422)]);

        $this->post(route('apply.store'), $this->step1())->assertRedirect();
        $application = Application::sole();
        $this->assertNotNull($application->ghl_error);
        $this->assertNull($application->ghl_document_id);

        $this->getJson(route('apply.status', $application))->assertOk()->assertJson(['signed' => false, 'agreement_sent' => false])
            ->assertJsonPath('error', "We couldn't prepare your agreement just now. Please try again.");

        $this->fakeApis();
        $this->postJson(route('apply.agreement', $application))->assertOk()->assertJson(['agreement_sent' => true, 'error' => null]);
        $this->assertSame('doc-1', $application->fresh()->ghl_document_id);
    }

    public function test_going_back_to_step_one_ignores_the_contact_this_application_created(): void
    {
        $this->fakeApis();
        $this->post(route('apply.store'), $this->step1());
        $application = Application::sole();

        // The workflow has since opened an opportunity on the contact this application created
        $this->fakeApis(ghl: [
            'duplicate' => ['id' => 'contact-new'],
            'opportunities' => [['id' => 'opp-1']],
            'upsert' => Http::response(['new' => false, 'contact' => ['id' => 'contact-new']]),
        ]);

        $this->put(route('apply.update', $application), $this->step1(['locations' => 3]))->assertSessionHasNoErrors();

        $application->refresh();
        $this->assertSame(3, $application->locations);
        $this->assertTrue($application->ghl_contact_created);
    }

    public function test_another_browser_cannot_use_the_application(): void
    {
        $this->fakeApis();
        $this->post(route('apply.store'), $this->step1());
        $application = Application::sole();

        $this->flushSession();

        $this->getJson(route('apply.status', $application))->assertForbidden();
        $this->postJson(route('apply.presign', $application), ['field' => 'driving_license', 'name' => 'id.pdf', 'size' => 10])->assertForbidden();
        $this->putJson(route('apply.update', $application), $this->step1())->assertForbidden();
    }
}
