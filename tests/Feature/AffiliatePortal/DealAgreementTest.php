<?php

namespace Tests\Feature\AffiliatePortal;

use App\Jobs\AffiliatePortal\SendDealAgreement;
use App\Jobs\MerchantApplication\PushApplicationToPipedrive;
use App\Models\AffiliatePortal\Deal;
use App\Models\MerchantApplication\Application;
use App\Services\AffiliatePortal\DealAgreement;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;

/** "Submit a Referral" sends the PandaDoc agreement; it can be resent; its PDF goes to Pipedrive. */
class DealAgreementTest extends PortalTestCase
{
    private const PD = 'https://api.pandadoc.com/public/v1';

    /** What the fakes answer; tests change these */
    private string $status = 'document.draft';

    private bool $ownerSigned = false;

    private int $sendCode = 200;

    private int $createCode = 201;

    private int $fileCode = 200;

    protected function setUp(): void
    {
        parent::setUp();
        Sleep::fake();
        Http::preventStrayRequests();
        config([
            'merchant-application.agreement_provider' => 'pandadoc',
            'merchant-application.pandadoc.api_key' => 'test-pd-key',
            'merchant-application.pandadoc.template_id' => 'tpl-pd',
            'affiliate-portal-pipedrive.enabled' => true,
            'services.pipedrive.base_url' => 'https://acme.pipedrive.com/v1',
            'services.pipedrive.api_key' => 'test-token',
        ]);

        Http::fake(function (Request $r) {
            $path = parse_url($r->url(), PHP_URL_PATH);

            if (str_starts_with($r->url(), self::PD)) {
                return match (true) {
                    str_contains($path, '/templates/') => Http::response([], 404),
                    str_ends_with($path, '/send') => $this->sendCode === 200
                        ? tap(Http::response(['status' => 'document.sent', 'recipients' => [['role' => 'Client', 'shared_link' => 'https://pd/link']]]), fn() => $this->status = 'document.sent')
                        : Http::response(['detail' => 'no'], $this->sendCode),
                    str_ends_with($path, '/download') => Http::response('%PDF-1.7 x'),
                    str_ends_with($path, '/details') => Http::response(['recipients' => [['role' => 'Client', 'shared_link' => 'https://pd/link', 'has_completed' => $this->ownerSigned]]]),
                    str_ends_with($path, '/documents') => Http::response(['id' => 'pd-1'], $this->createCode),
                    default => Http::response(['id' => 'pd-1', 'status' => $this->status]),
                };
            }

            return match (true) {
                str_contains($path, '/dealFields') => Http::response(['data' => [['key' => 'affkey', 'name' => 'Affiliate']]]),
                str_contains($path, '/search') => Http::response(['data' => ['items' => []]]),
                $path === '/v1/files' => Http::response($this->fileCode === 200 ? ['data' => ['id' => random_int(1000, 9999)]] : [], $this->fileCode),
                (bool) preg_match('#/persons/\d+/deals#', $path) => Http::response(['data' => []]),
                default => Http::response(['data' => ['id' => 900]]),
            };
        });
    }

    private function submit(): Deal
    {
        $this->post(route('portal.deals.store'), [
            'business_name' => 'Harbor Street Grill', 'address' => '12 Court St, Brooklyn, NY 11201, USA', 'business_type' => Deal::BUSINESS_TYPES[0],
            'locations' => 1, 'owner_first_name' => 'Sam', 'owner_last_name' => 'Lee', 'owner_phone' => '(646) 555-0199', 'owner_email' => 'sam@example.com',
        ])->assertRedirect();

        return Deal::firstOrFail();
    }

    private function calls(string $end, string $method = 'POST'): int
    {
        return Http::recorded(fn(Request $r) => $r->method() === $method && str_ends_with(parse_url($r->url(), PHP_URL_PATH), $end))->count();
    }

    private function files(string $name): int
    {
        return Http::recorded(fn(Request $r) => str_contains($r->url(), '/v1/files') && str_contains($r->body(), $name))->count();
    }

    public function test_submitting_a_referral_sends_the_agreement_and_puts_it_on_the_pipedrive_deal(): void
    {
        $this->signIn();
        $deal = $this->submit();

        $this->assertSame('sent', $deal->agreement_status);
        $this->assertNotNull($deal->agreement_sent_at);
        $this->assertSame('referred', $deal->stage);
        $this->assertSame(1, $this->calls('/send'));
        Http::assertSent(fn(Request $r) => $r->url() === self::PD . '/documents'
            && $r['recipients'][0]['email'] === 'sam@example.com' && $r['recipients'][0]['role'] === 'Client'
            && $r['recipients'][1]['email'] === 'janedoe@example.com'
            && $r['fields']['Organization.Address.House']['value'] === '12'
            && $r['fields']['Organization.Address.Street']['value'] === 'Court St'
            && $r['fields']['Organization.Address.City']['value'] === 'Brooklyn'
            && $r['fields']['Organization.Address.State']['value'] === 'NY'
            && $r['fields']['Organization.Address.ZIP']['value'] === '11201');
        $this->assertSame(1, $this->files('agreement-sent-harbor-street-grill.pdf'));
        $this->assertNotNull($deal->agreement_file_id);

        // Nothing is sent or attached twice
        app(DealAgreement::class)->send($deal);
        $this->artisan('portal:check-agreements');
        $this->assertSame(1, $this->calls('/send'));
        $this->assertSame(1, $this->files('agreement-sent'));
        $this->post(route('portal.deals.agreement', $deal))->assertSessionHas('error');
        $this->assertSame(1, $this->calls('/documents'));
    }

    public function test_the_signed_copy_follows_once_the_owner_signs(): void
    {
        $this->signIn();
        $deal = $this->submit();
        $this->ownerSigned = true;
        $this->status = 'document.viewed';

        $body = json_encode([['data' => ['id' => 'pd-1']]]);
        config(['merchant-application.pandadoc.webhook_key' => 'k']);
        $this->call('POST', route('apply.pandadoc-webhook', ['signature' => hash_hmac('sha256', $body, 'k')]), content: $body)->assertNoContent();

        $deal->refresh();
        $this->assertSame('signed', $deal->agreement_status);
        $this->assertSame('referred', $deal->stage);
        $this->assertSame(1, $this->files('agreement-signed-harbor-street-grill.pdf'));
        $this->get(route('portal.deals.index', ['deal' => $deal->id]))->assertSee('Signed on')->assertDontSee('Resend agreement');
    }

    public function test_a_refused_agreement_shows_resend_and_resending_works(): void
    {
        $this->signIn();
        $this->sendCode = 403;
        $deal = $this->submit();

        $this->assertSame('failed', $deal->agreement_status);
        $this->get(route('portal.deals.index', ['deal' => $deal->id]))->assertSee('Resend agreement')->assertSee('did not go out');

        $this->sendCode = 200;
        $this->post(route('portal.deals.agreement', $deal))->assertSessionHas('success');
        $this->assertSame('sent', $deal->fresh()->agreement_status);
        // The same draft was sent, not a second document
        $this->assertSame(1, $this->calls('/documents'));
    }

    public function test_a_pandadoc_outage_does_not_stop_the_referral(): void
    {
        $this->signIn();
        Queue::fake();
        $deal = $this->submit();
        Queue::assertPushed(SendDealAgreement::class, 1);

        $this->createCode = 500;
        $this->post(route('portal.deals.agreement', $deal->forceFill(['agreement_status' => 'failed'])->save() ? $deal : null))->assertSessionHas('error');
        $this->assertSame('failed', $deal->fresh()->agreement_status);
        $this->assertNull($deal->fresh()->agreement_document_id);
    }

    public function test_a_corrected_owner_email_can_get_a_new_agreement(): void
    {
        $this->signIn();
        $deal = $this->submit();
        $deal->update(['owner_email' => 'right@example.com']);
        $this->status = 'document.draft';

        $this->get(route('portal.deals.index', ['deal' => $deal->id]))->assertSee('Resend agreement');
        $this->post(route('portal.deals.agreement', $deal))->assertSessionHas('success');

        $this->assertSame('right@example.com', $deal->fresh()->agreement_email);
        $this->assertSame(2, $this->calls('/documents'));
    }

    public function test_a_failed_pipedrive_upload_is_tried_again(): void
    {
        $account = $this->signIn();
        $deal = $this->makeDeal($account);
        $deal->forceFill(['pipedrive_deal_id' => 900, 'agreement_status' => 'sent', 'agreement_document_id' => 'pd-1', 'agreement_email' => 'sam@example.com',
            'agreement_started_at' => now(), 'agreement_sent_at' => now()])->save();
        $this->status = 'document.sent';

        $this->artisan('portal:check-agreements')->assertSuccessful();
        $this->assertNotNull($deal->fresh()->agreement_file_id);
    }

    public function test_another_affiliates_deal_is_a_404(): void
    {
        $deal = $this->makeDeal($this->makeAccount('other'));
        $this->signIn();

        $this->post(route('portal.deals.agreement', $deal))->assertNotFound();
        $this->post(route('portal.applications.resend-agreement', $this->application($deal->affiliate_id)))->assertNotFound();
        $this->assertSame(0, $this->calls('/documents'));
    }

    public function test_with_ghl_agreements_nothing_changes_for_portal_deals(): void
    {
        config(['merchant-application.agreement_provider' => 'ghl']);
        $this->signIn();
        $deal = $this->submit();

        $this->assertNull($deal->agreement_status);
        $this->get(route('portal.deals.index', ['deal' => $deal->id]))->assertOk()->assertDontSee('Send agreement');
    }

    public function test_cards_say_where_the_deal_came_from(): void
    {
        $account = $this->signIn();
        $this->assertSame('Submitted by you', $this->makeDeal($account)->origin()[0]);

        $imported = $this->makeDeal($account);
        $imported->forceFill(['source' => 'pipedrive', 'pipedrive_deal_id' => 77])->save();
        $this->assertSame('Added by DPS', $imported->fresh()->origin()[0]);

        $this->application($account->affiliate_id)->forceFill(['pipedrive_deal_id' => 77])->save();
        $this->assertSame('Via your link', $imported->fresh()->origin()[0]);

        $this->get(route('portal.deals.index'))->assertOk()->assertSee('Submitted by you')->assertSee('Via your link')->assertDontSee('Added by DPS');
    }

    public function test_an_application_whose_agreement_failed_can_be_resent(): void
    {
        $account = $this->signIn();
        $application = $this->application($account->affiliate_id, ['ghl_error' => 'PandaDoc agreement create failed (500).']);

        $this->get(route('portal.applications.index'))->assertSee('Agreement not sent')->assertSee('Resend agreement');
        $this->post(route('portal.applications.resend-agreement', $application))->assertSessionHas('success');

        $this->assertNull($application->fresh()->ghl_error);
        $this->get(route('portal.applications.index'))->assertSee('Waiting for the owner to sign')->assertSee('Agreement sent')->assertDontSee('Resend agreement');
    }

    public function test_a_signed_application_puts_the_agreement_on_its_pipedrive_deal_once(): void
    {
        $application = $this->application(null, ['signed_at' => now(), 'status' => 'signed', 'ghl_document_id' => 'pd-1', 'agreement_provider' => 'pandadoc']);

        PushApplicationToPipedrive::dispatch($application->id);
        Cache::flush();
        PushApplicationToPipedrive::dispatch($application->id);

        $this->assertSame(1, $this->files('agreement-signed-bella-notte.pdf'));
        $this->assertNotNull($application->fresh()->agreement_signed_file_id);
    }

    private function application(?int $affiliateId, array $attributes = []): Application
    {
        return Application::create($attributes + [
            'affiliate_id' => $affiliateId, 'status' => 'step1_done', 'place_id' => 'p1', 'business_name' => 'Bella Notte', 'address' => '12 Court St, Brooklyn, NY 11201, USA',
            'street' => '12 Court St', 'city' => 'Brooklyn', 'state' => 'NY', 'postal_code' => '11201', 'google_rating' => 4.5, 'google_types' => ['restaurant'],
            'establishment_type' => 'Fine dining', 'locations' => 1, 'owner_first_name' => 'Sam', 'owner_last_name' => 'Lee', 'owner_email' => 'sam@example.com', 'owner_phone' => '6465550199',
        ]);
    }
}
