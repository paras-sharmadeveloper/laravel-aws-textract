<?php

namespace Tests\Feature\AffiliatePortal;

use App\Jobs\AffiliatePortal\PullDealFromPipedrive;
use App\Jobs\AffiliatePortal\SyncDealToPipedrive;
use App\Models\AffiliatePortal\Commission;
use App\Models\AffiliatePortal\Deal;
use App\Models\AffiliatePortal\DealDocument;
use App\Models\AffiliatePortal\PortalNotification;
use App\Services\AffiliatePortal\Pipedrive\CommissionSync;
use App\Services\AffiliatePortal\Pipedrive\DealPuller;
use App\Services\AffiliatePortal\Pipedrive\DealPusher;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

class PipedriveSyncTest extends PortalTestCase
{
    private array $fields;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'affiliate-portal-pipedrive.enabled' => true,
            'services.pipedrive.base_url' => 'https://acme.pipedrive.com/v1',
            'services.pipedrive.api_key' => 'test-token',
            'services.pipedrive.owner_id' => 7,
        ]);
        $this->fields = [
            ['key' => 'affkey', 'name' => 'Affiliate'],
            ['key' => 'fundkey', 'name' => 'Funding'],
            ['key' => 'commkey', 'name' => 'Affiliate Commission'],
            ['key' => 'channel', 'name' => 'Source channel', 'options' => [['id' => 119, 'label' => 'Affiliate - MCA Broker']]],
        ];
    }

    /** Fake Pipedrive. $deals: existing open deals on the owner; $won: the won-deals list. */
    private function fakePipedrive(array $deals = [], array $won = [], ?array $single = null): void
    {
        Http::fake(function (Request $r) use ($deals, $won, $single) {
            $url = $r->url();
            $path = parse_url($url, PHP_URL_PATH);

            return match (true) {
                str_contains($path, '/dealFields') => Http::response(['data' => $this->fields]),
                str_contains($path, '/persons/search') => Http::response(['data' => ['items' => []]]),
                str_contains($path, '/organizations/search') => Http::response(['data' => ['items' => []]]),
                $path === '/v1/persons' => Http::response(['data' => ['id' => str_contains($r->body(), 'janedoe@example.com') ? 501 : 500]]),
                $path === '/v1/organizations' => Http::response(['data' => ['id' => 600]]),
                (bool) preg_match('#/persons/\d+/deals#', $path) => Http::response(['data' => $deals]),
                $path === '/v1/deals' && $r->method() === 'POST' => Http::response(['data' => ['id' => 900]]),
                $path === '/v1/deals' => Http::response(['data' => $won, 'additional_data' => ['pagination' => ['more_items_in_collection' => false]]]),
                (bool) preg_match('#/deals/\d+$#', $path) => Http::response(['data' => $single]),
                $path === '/v1/notes' => Http::response(['data' => ['id' => 1]]),
                $path === '/v1/files' => Http::response(['data' => ['id' => random_int(1000, 9999)]]),
                default => Http::response(['error' => 'unexpected ' . $path], 500),
            };
        });
    }

    public function test_sync_is_off_in_tests_by_default(): void
    {
        config(['affiliate-portal-pipedrive.enabled' => false]);
        Queue::fake();

        SyncDealToPipedrive::dispatchFor($this->makeDeal($this->makeAccount()));

        Queue::assertNothingPushed();
    }

    public function test_submitting_a_deal_queues_the_push(): void
    {
        Queue::fake();
        $this->signIn();

        $this->post(route('portal.deals.store'), [
            'business_name' => 'Harbor Street Grill', 'address' => '1 Main St, New York, NY', 'business_type' => Deal::BUSINESS_TYPES[0],
            'locations' => 1, 'owner_first_name' => 'Sam', 'owner_last_name' => 'Lee', 'owner_phone' => '(646) 555-0199', 'owner_email' => 'sam@example.com',
        ])->assertRedirect();

        Queue::assertPushed(SyncDealToPipedrive::class, fn($job) => $job->dealId === Deal::firstOrFail()->id);
    }

    public function test_push_creates_person_org_and_deal_with_affiliate_and_channel_once(): void
    {
        $this->fakePipedrive();
        $deal = $this->makeDeal($this->makeAccount());

        app(DealPusher::class)->push($deal);
        app(DealPusher::class)->push($deal);

        $deal->refresh();
        $this->assertSame(900, (int) $deal->pipedrive_deal_id);
        $this->assertSame(500, (int) $deal->pipedrive_person_id);
        $this->assertNull($deal->pipedrive_error);

        $posts = Http::recorded(fn(Request $r) => $r->method() === 'POST' && parse_url($r->url(), PHP_URL_PATH) === '/v1/deals');
        $this->assertCount(1, $posts);
        $payload = $posts->first()[0]->data();
        $this->assertSame('Harbor Street Grill', $payload['title']);
        $this->assertSame(9, $payload['pipeline_id']);
        $this->assertSame(77, $payload['stage_id']);
        $this->assertSame(501, $payload['affkey']);
        $this->assertSame(119, $payload['channel']);
        $this->assertSame($deal->affiliate->link(), $payload['channel_id']);
        Http::assertSent(fn(Request $r) => str_ends_with(parse_url($r->url(), PHP_URL_PATH), '/notes') && str_contains($r['content'], 'Affiliate Portal'));

        // Documents wait for Docs In
        Http::assertNotSent(fn(Request $r) => str_ends_with(parse_url($r->url(), PHP_URL_PATH), '/files'));
    }

    public function test_an_open_deal_with_the_same_title_is_reused_not_duplicated(): void
    {
        $this->fakePipedrive(deals: [['id' => 777, 'title' => 'harbor street grill']]);
        $deal = $this->makeDeal($this->makeAccount());

        app(DealPusher::class)->push($deal);

        $this->assertSame(777, (int) $deal->fresh()->pipedrive_deal_id);
        Http::assertNotSent(fn(Request $r) => $r->method() === 'POST' && parse_url($r->url(), PHP_URL_PATH) === '/v1/deals');
    }

    public function test_documents_go_to_the_deal_once_it_is_docs_in(): void
    {
        Storage::fake('local');
        $this->fakePipedrive();
        $deal = $this->makeDeal($this->makeAccount(), ['stage' => 'docs_in']);
        foreach (['bank', 'bank'] as $i => $category) {
            Storage::disk('local')->put("d/{$i}.pdf", 'pdf');
            DealDocument::create(['portal_deal_id' => $deal->id, 'category' => $category, 'original_name' => "stmt{$i}.pdf", 'disk' => 'local', 'path' => "d/{$i}.pdf", 'size' => 3]);
        }

        app(DealPusher::class)->push($deal);
        app(DealPusher::class)->push($deal);

        $this->assertCount(2, Http::recorded(fn(Request $r) => str_ends_with(parse_url($r->url(), PHP_URL_PATH), '/files')));
        $this->assertSame(0, DealDocument::whereNull('pipedrive_file_id')->count());
    }

    public function test_pipedrive_stages_move_the_card_and_won_becomes_funded_with_a_commission(): void
    {
        $this->fakePipedrive();
        $account = $this->makeAccount();
        $deal = $this->makeDeal($account, ['stage' => 'docs_in']);
        $deal->forceFill(['pipedrive_deal_id' => 900])->save();
        $puller = app(DealPuller::class);

        $puller->apply(['id' => 900, 'status' => 'open', 'pipeline_id' => 9, 'stage_id' => 77]);
        $this->assertSame('docs_in', $deal->fresh()->stage, 'Deal In leaves the portal stage alone');

        $puller->apply(['id' => 900, 'status' => 'open', 'pipeline_id' => 9, 'stage_id' => 82]);
        $this->assertSame('app_signed', $deal->fresh()->stage);

        $puller->apply(['id' => 900, 'status' => 'open', 'pipeline_id' => 9, 'stage_id' => 88]);
        $this->assertSame('funding_queue', $deal->fresh()->stage);

        $puller->apply(['id' => 900, 'status' => 'lost', 'pipeline_id' => 9, 'stage_id' => 88]);
        $this->assertSame('lost', $deal->fresh()->stage);

        $puller->apply(['id' => 900, 'status' => 'won', 'pipeline_id' => 9, 'stage_id' => 85, 'won_time' => '2026-12-05 10:00:00',
            'title' => 'Harbor Street Grill', 'org_id' => ['name' => 'Harbor Street Grill LLC'], 'fundkey' => 50000, 'commkey' => 1250.5]);
        $this->assertSame('funded', $deal->fresh()->stage);

        $commission = Commission::firstOrFail();
        $this->assertSame($account->affiliate_id, $commission->affiliate_id);
        // The DBA (deal title), not the LLC
        $this->assertSame('Harbor Street Grill', $commission->merchant_name);
        $this->assertSame('50000.00', $commission->funded_amount);
        $this->assertSame('1250.50', $commission->amount);
        // Rate = 1,250.50 ÷ 50,000; a commission set in Pipedrive counts as paid
        $this->assertSame('2.50', $commission->rate);
        $this->assertSame('paid', $commission->status);
        $this->assertNotNull($commission->paid_at);
        $this->assertSame('2026-12-05', $commission->funded_at->toDateString());
        $this->assertSame(1, PortalNotification::where('title', 'like', 'Commission added%')->count());
    }

    public function test_won_deals_from_outside_the_portal_match_the_affiliate_by_email_and_missing_commission_stays_empty(): void
    {
        $account = $this->makeAccount();
        $this->fields = array_values(array_filter($this->fields, fn($f) => $f['name'] !== 'Affiliate Commission'));
        $this->fakePipedrive(won: [
            ['id' => 1157, 'status' => 'won', 'title' => 'Casa Lupita', 'won_time' => '2026-11-30 09:00:00', 'fundkey' => 80000,
                'affkey' => ['name' => 'Jane Doe', 'email' => [['value' => 'JaneDoe@example.com', 'primary' => true]], 'value' => 2185]],
            ['id' => 1158, 'status' => 'won', 'title' => 'Not ours', 'won_time' => '2026-11-30 09:00:00',
                'affkey' => ['name' => 'Someone', 'email' => [['value' => 'nobody@example.com']], 'value' => 1]],
        ]);
        Commission::create(['affiliate_id' => $account->affiliate_id, 'merchant_name' => 'Reopened', 'funded_at' => '2026-11-01', 'funded_amount' => 1, 'amount' => 1, 'status' => 'upcoming'])
            ->forceFill(['pipedrive_deal_id' => 42])->save();

        $this->assertSame(1, app(CommissionSync::class)->syncAll());

        $row = Commission::where('pipedrive_deal_id', 1157)->firstOrFail();
        $this->assertSame($account->affiliate_id, $row->affiliate_id);
        $this->assertNull($row->amount);
        $this->assertNull(Commission::where('pipedrive_deal_id', 42)->first(), 'No longer won, not paid: removed');

        $this->signIn($account);
        $this->get(route('portal.commissions'))->assertSee('Casa Lupita')->assertSee('Not set yet');
    }

    public function test_webhook_needs_basic_auth_and_queues_a_fresh_read(): void
    {
        Queue::fake();
        $payload = ['meta' => ['entity' => 'deal', 'action' => 'change'], 'data' => ['id' => 900, 'stage_id' => 85]];

        $this->postJson(route('portal.webhooks.pipedrive'), $payload)->assertStatus(401);

        config(['affiliate-portal-pipedrive.webhook.user' => 'pd', 'affiliate-portal-pipedrive.webhook.password' => 'secret']);
        $this->postJson(route('portal.webhooks.pipedrive'), $payload, ['Authorization' => 'Basic ' . base64_encode('pd:wrong')])->assertStatus(401);
        $this->postJson(route('portal.webhooks.pipedrive'), $payload, ['Authorization' => 'Basic ' . base64_encode('pd:secret')])->assertOk();
        $this->postJson(route('portal.webhooks.pipedrive'), ['meta' => ['object' => 'deal'], 'current' => ['id' => 901]], ['Authorization' => 'Basic ' . base64_encode('pd:secret')])->assertOk();
        $this->postJson(route('portal.webhooks.pipedrive'), ['meta' => ['entity' => 'person'], 'data' => ['id' => 5]], ['Authorization' => 'Basic ' . base64_encode('pd:secret')])->assertOk();

        Queue::assertPushed(PullDealFromPipedrive::class, 2);
        Queue::assertPushed(PullDealFromPipedrive::class, fn($job) => $job->pipedriveDealId === 900);
        Queue::assertPushed(PullDealFromPipedrive::class, fn($job) => $job->pipedriveDealId === 901);
    }

    public function test_scheduled_command_pushes_pending_deals_and_refreshes_stages(): void
    {
        $this->fakePipedrive(single: ['id' => 900, 'status' => 'open', 'pipeline_id' => 9, 'stage_id' => 93]);
        $deal = $this->makeDeal($this->makeAccount());

        $this->artisan('portal:pipedrive-sync')->assertSuccessful();

        $deal->refresh();
        $this->assertSame(900, (int) $deal->pipedrive_deal_id);
        $this->assertSame('app_out', $deal->stage);
    }

    public function test_push_failure_is_recorded_on_the_deal(): void
    {
        Http::fake(['*' => Http::response(['error' => 'Unauthorized'], 401)]);
        $deal = $this->makeDeal($this->makeAccount());

        try {
            app(DealPusher::class)->push($deal);
            $this->fail('Expected the push to fail');
        } catch (\RuntimeException $e) {
            $this->assertStringNotContainsString('test-token', $e->getMessage());
        }

        $this->assertStringContainsString('HTTP 401', $deal->fresh()->pipedrive_error);
    }

    public function test_a_field_added_in_pipedrive_later_is_found_without_waiting_for_the_cache(): void
    {
        $api = app(\App\Services\AffiliatePortal\Pipedrive\PipedriveClient::class);
        $all = $this->fields;
        $this->fields = array_values(array_filter($all, fn($f) => $f['name'] !== 'Affiliate Commission'));
        $this->fakePipedrive();
        $this->assertSame('fundkey', $api->fieldKey('Funding'));

        $this->fields = $all;
        $this->assertSame('commkey', $api->fieldKey('affiliate commission'));
    }
}
