<?php

namespace Tests\Feature\MerchantApplication;

use App\Models\Affiliate;
use App\Models\Lead;
use App\Models\MerchantApplication\Application;
use App\Services\MerchantApplication\PipedriveApplication;
use App\Services\PipedriveService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

/**
 * Step 1 blocks an address that already has a deal in Pipedrive; a signed application
 * becomes a Pipedrive deal right away; documents later go to that same deal.
 */
class PipedriveApplicationTest extends ApplicationTestCase
{
    private const PD = 'https://acme.pipedrive.com/v1';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'affiliate-portal-pipedrive.enabled' => true,
            'services.pipedrive.base_url' => self::PD,
            'services.pipedrive.api_key' => 'test-token',
            'services.pipedrive.owner_id' => 7,
        ]);
    }

    /** Google + GHL as usual, plus Pipedrive. $orgs: address search results; $deals: org id => deals. */
    private function fakeAll(array $orgs = [], array $deals = [], bool $pipedriveDown = false): void
    {
        $this->fakeApis(ghl: ['documents' => Http::response(['documents' => [$this->ghlDocument(signed: true)]])]);

        Http::fake(function (Request $r) use ($orgs, $deals, $pipedriveDown) {
            if (!str_starts_with($r->url(), self::PD)) {
                return null;
            }
            if ($pipedriveDown) {
                return Http::response(['error' => 'down'], 503);
            }
            $path = parse_url($r->url(), PHP_URL_PATH);

            return match (true) {
                $path === '/v1/organizations/search' => Http::response(['data' => ['items' => array_map(fn($o) => ['item' => $o], $orgs)]]),
                (bool) preg_match('#^/v1/organizations/(\d+)/deals$#', $path, $m) => Http::response(['data' => $deals[(int) $m[1]] ?? null]),
                str_contains($path, '/dealFields') => Http::response(['data' => [['key' => 'affkey', 'name' => 'Affiliate'], ['key' => 'channel', 'name' => 'Source channel', 'options' => [['id' => 119, 'label' => 'Affiliate - MCA Broker']]]]]),
                $path === '/v1/persons/search' => Http::response(['data' => ['items' => []]]),
                $path === '/v1/persons' => Http::response(['data' => ['id' => str_contains($r->body(), 'jane@example.com') ? 501 : 500]]),
                $path === '/v1/organizations' => Http::response(['data' => ['id' => 600]]),
                $path === '/v1/deals' => Http::response(['data' => ['id' => 900]]),
                $path === '/v1/notes' => Http::response(['data' => ['id' => 1]]),
                $r->method() === 'PUT' => Http::response(['data' => ['id' => 1]]),
                default => Http::response(['error' => 'unexpected ' . $path], 500),
            };
        });
    }

    private function org(int $id, string $address): array
    {
        return ['id' => $id, 'name' => 'Some Org', 'address' => $address];
    }

    public function test_an_address_with_a_deal_in_pipedrive_is_blocked_on_step_one(): void
    {
        $this->fakeAll(orgs: [$this->org(41, '12 Court Street, Brooklyn, NY 11201, USA')], deals: [41 => [['id' => 5, 'status' => 'lost']]]);

        $this->post(route('apply.store'), $this->step1())->assertSessionHasErrors('existing');

        $this->assertSame(0, Application::count());
        $this->get(route('apply.check', ['place_id' => self::PLACE_ID]))->assertOk()
            ->assertJson(['ok' => false, 'message' => config('merchant-application.pipedrive.existing_message')]);
    }

    public function test_an_organization_without_deals_or_at_another_address_does_not_block(): void
    {
        $this->fakeAll(orgs: [
            $this->org(41, '12 Court St, Brooklyn, NY 11201'),        // same address, no deals
            $this->org(42, '12 Court St, Albany, NY 12207'),          // other ZIP
            $this->org(43, '120 Court St, Brooklyn, NY 11201'),       // other number
        ], deals: [42 => [['id' => 6]], 43 => [['id' => 7]]]);

        $this->get(route('apply.check', ['place_id' => self::PLACE_ID]))->assertOk()->assertJson(['ok' => true]);
        $this->post(route('apply.store'), $this->step1())->assertSessionHasNoErrors();
        $this->assertSame(1, Application::count());
    }

    public function test_queens_numbers_units_and_short_street_names_match(): void
    {
        $this->fakeAll(orgs: [
            $this->org(51, '17207 Baisley Blvd #2, Jamaica, NY 11434, USA'),
            $this->org(52, '2799 NY-112, Medford, NY 11763, USA'),
        ], deals: [51 => [['id' => 1]], 52 => [['id' => 2]]]);
        $check = app(PipedriveApplication::class);

        $this->assertFalse($check->existingCheck(['street' => '172-07 Baisley Boulevard', 'postal_code' => '11434', 'city' => 'Queens'])['ok']);
        $this->assertFalse($check->existingCheck(['street' => '2799 New York 112', 'street_short' => '2799 NY-112', 'postal_code' => '11763', 'city' => 'Medford'])['ok']);
        $this->assertTrue($check->existingCheck(['street' => '172-07 Baisley Boulevard', 'postal_code' => '11001', 'city' => 'Floral Park'])['ok']);
        $this->assertTrue($check->existingCheck(['street' => '172-09 Baisley Boulevard', 'postal_code' => '11434', 'city' => 'Queens'])['ok']);
    }

    public function test_pipedrive_down_fails_closed(): void
    {
        $this->fakeAll(pipedriveDown: true);

        $this->get(route('apply.check', ['place_id' => self::PLACE_ID]))->assertStatus(503);
        $this->post(route('apply.store'), $this->step1())->assertSessionHasErrors('existing');
        $this->assertSame(0, Application::count());
    }

    public function test_signing_creates_the_deal_in_app_signed_with_the_affiliate(): void
    {
        Affiliate::create(['name' => 'Jane Doe', 'slug' => 'janedoe', 'email' => 'jane@example.com']);
        $this->fakeAll();
        $this->post(route('apply.store'), $this->step1(['affiliate' => 'janedoe']));
        $application = Application::sole();

        $this->travel(10)->seconds();
        $this->getJson(route('apply.status', $application))->assertJson(['signed' => true]);

        $application->refresh();
        $this->assertSame([500, 600, 900], [(int) $application->pipedrive_person_id, (int) $application->pipedrive_org_id, (int) $application->pipedrive_deal_id]);
        $this->assertNull($application->pipedrive_error);

        $deal = Http::recorded(fn(Request $r) => $r->method() === 'POST' && parse_url($r->url(), PHP_URL_PATH) === '/v1/deals')->sole()[0]->data();
        $this->assertSame(9, $deal['pipeline_id']);
        $this->assertSame(92, $deal['stage_id']);
        $this->assertSame(501, $deal['affkey']);
        $this->assertSame(119, $deal['channel']);
        Http::assertSent(fn(Request $r) => parse_url($r->url(), PHP_URL_PATH) === '/v1/organizations' && $r['address'] === '12 Court St, Brooklyn, NY 11201, USA');

        // Once only
        app(PipedriveApplication::class)->push($application->fresh());
        $this->assertCount(1, Http::recorded(fn(Request $r) => $r->method() === 'POST' && parse_url($r->url(), PHP_URL_PATH) === '/v1/deals'));
    }

    public function test_documents_sent_later_carry_the_deal_to_the_lead(): void
    {
        Queue::fake();
        $application = $this->signedApplication();
        $application->forceFill(['pipedrive_person_id' => 500, 'pipedrive_org_id' => 600, 'pipedrive_deal_id' => 900])->save();
        foreach (['driving_license' => 1, 'statement_bank' => 3, 'statement_ccp' => 3] as $field => $count) {
            for ($i = 0; $i < $count; $i++) {
                $application->files()->create(['field' => $field, 's3_key' => "k/$field-$i.pdf", 'original_name' => "$field-$i.pdf", 'size' => 10, 'uploaded_by' => 'applicant']);
            }
        }

        $this->postJson(route('apply.submit', $application))->assertOk();

        $lead = Lead::sole();
        $this->assertSame([500, 600, 900], [(int) $lead->pipedrive_person_id, (int) $lead->pipedrive_org_id, (int) $lead->pipedrive_deal_id]);
    }

    public function test_the_lead_pipeline_reuses_the_deal_and_adds_the_document_details(): void
    {
        $this->fakeAll();

        $ids = app(PipedriveService::class)->processLead(
            ['business_name' => 'Bella Notte Trattoria', 'identification_number' => '12-3456789', 'bank_name' => 'chase', 'routing_number' => '021000021', 'account_number' => '.', 'date_of_birth' => '1980-01-02'],
            null,
            ['person_id' => 500, 'org_id' => 600, 'deal_id' => 900],
        );

        $this->assertSame(900, (int) $ids['deal_id']);
        Http::assertNotSent(fn(Request $r) => $r->method() === 'POST' && str_ends_with(parse_url($r->url(), PHP_URL_PATH), '/deals'));
        Http::assertSent(fn(Request $r) => $r->method() === 'PUT' && str_ends_with(parse_url($r->url(), PHP_URL_PATH), '/organizations/600')
            && $r['a5caf4d8d131d8b6d965dc17a52d08de2d433bd9'] === '123456789' && $r['87e4f8286776a95af868610d3c73af929b7da72f'] === 'Chase'
            && !isset($r['7a749d6ff1cf7de4ecaa2ad3ffc8b35e1f1442a7']));
        Http::assertSent(fn(Request $r) => $r->method() === 'PUT' && str_ends_with(parse_url($r->url(), PHP_URL_PATH), '/persons/500')
            && $r['c1370eac8a04feabd3a533ed981bf9a1a498b4a6'] === '1980-01-02');
    }
}
