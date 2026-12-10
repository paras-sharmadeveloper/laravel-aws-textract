<?php

namespace Tests\Feature\AffiliatePortal;

use App\Models\AffiliatePortal\Commission;
use App\Models\AffiliatePortal\Deal;
use App\Models\Lead;
use App\Services\AffiliatePortal\LeadDeals;
use App\Services\AffiliatePortal\Pipedrive\DealImporter;
use App\Services\AffiliatePortal\Pipedrive\DealPuller;
use App\Services\AffiliatePortal\Pipedrive\DealPusher;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/** Merchants deals in Pipedrive (open and won) show on the matching affiliate's My deals board. */
class PipedriveImportTest extends PortalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'affiliate-portal-pipedrive.enabled' => true,
            'services.pipedrive.base_url' => 'https://acme.pipedrive.com/v1',
            'services.pipedrive.api_key' => 'test-token',
        ]);
    }

    private function pdDeal(int $id, array $overrides = []): array
    {
        return array_replace([
            'id' => $id,
            'title' => "Taqueria $id",
            'status' => 'open',
            'pipeline_id' => 9,
            'stage_id' => 93,
            'add_time' => '2026-11-01 15:00:00',
            'stage_change_time' => '2026-11-10 15:00:00',
            'won_time' => null,
            'org_id' => ['name' => "Taqueria $id Holdings LLC", 'value' => 700 + $id, 'address' => '5 Main St, Queens, NY'],
            'person_id' => ['name' => 'Rosa Diaz', 'value' => 800 + $id,
                'email' => [['value' => 'rosa@example.com', 'primary' => true]], 'phone' => [['value' => '(646) 555-0123', 'primary' => true]]],
            'affkey' => ['name' => 'Jane Doe', 'value' => 501, 'email' => [['value' => 'JaneDoe@Example.com', 'primary' => true]]],
            'fundkey' => 50000,
            'commkey' => 1500,
        ], $overrides);
    }

    /** $open / $won: the /deals lists; $single: answers for /deals/{id}. */
    private function fake(array $open = [], array $won = [], array $single = [], array $lost = []): void
    {
        // Start clean: an earlier fake would otherwise answer first
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(function (Request $r) use ($open, $won, $single, $lost) {
            $path = parse_url($r->url(), PHP_URL_PATH);
            parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $q);

            return match (true) {
                str_contains($path, '/dealFields') => Http::response(['data' => [
                    ['key' => 'affkey', 'name' => 'Affiliate'], ['key' => 'fundkey', 'name' => 'Funding'], ['key' => 'commkey', 'name' => 'Affiliate Commission'],
                ]]),
                $path === '/v1/deals' => Http::response(['data' => ['won' => $won, 'lost' => $lost][$q['status'] ?? ''] ?? $open,
                    'additional_data' => ['pagination' => ['more_items_in_collection' => false]]]),
                (bool) preg_match('#/(persons|organizations)/\d+/deals$#', $path) => Http::response(['data' => array_values(array_filter($single, 'is_array'))]),
                (bool) preg_match('#/deals/(\d+)$#', $path, $m) => ($single[(int) $m[1]] ?? null) === 404
                    ? Http::response(['success' => false, 'error' => 'Deal not found'], 404)
                    : Http::response(['data' => $single[(int) $m[1]] ?? null]),
                default => Http::response(['error' => 'unexpected ' . $path], 500),
            };
        });
    }

    public function test_open_and_won_merchants_deals_come_in_for_the_affiliate_matched_by_email(): void
    {
        $account = $this->signIn();
        $this->fake(
            open: [$this->pdDeal(1), $this->pdDeal(2, ['stage_id' => 77]), $this->pdDeal(3, ['pipeline_id' => 3])],
            won: [$this->pdDeal(4, ['status' => 'won', 'won_time' => '2026-11-20 15:00:00'])],
        );

        $seen = app(DealPuller::class)->importAll();

        $this->assertEqualsCanonicalizing([1, 2, 4], $seen);
        $deals = Deal::orderBy('pipedrive_deal_id')->get()->keyBy('pipedrive_deal_id');
        $this->assertCount(3, $deals);
        $this->assertSame('app_out', $deals[1]->stage);
        $this->assertSame('docs_in', $deals[2]->stage, 'Deal In shows as Docs In');
        $this->assertSame('funded', $deals[4]->stage);
        $this->assertSame($account->affiliate_id, $deals[1]->affiliate_id);
        $this->assertSame(DealImporter::SOURCE, $deals[1]->source);
        $this->assertSame('Taqueria 1', $deals[1]->business_name);
        $this->assertSame(['Rosa', 'Diaz', 'rosa@example.com', '6465550123'], [$deals[1]->owner_first_name, $deals[1]->owner_last_name, $deals[1]->owner_email, $deals[1]->owner_phone]);
        $this->assertSame('2026-11-01', $deals[1]->created_at->toDateString());

        // The won deal brings its commission, tied to the card
        $this->assertSame($deals[4]->id, Commission::where('pipedrive_deal_id', 4)->value('portal_deal_id'));

        $this->get(route('portal.deals.index'))->assertOk()->assertSee('Taqueria 1')->assertSee('Taqueria 4')->assertDontSee('Taqueria 3');

        // Running again adds nothing
        app(DealPuller::class)->importAll();
        $this->assertSame(3, Deal::count());
    }

    public function test_deals_without_a_matching_affiliate_are_skipped(): void
    {
        $this->makeAccount();
        $this->fake(open: [
            $this->pdDeal(1, ['affkey' => ['name' => 'Stranger', 'value' => 9, 'email' => [['value' => 'nobody@example.com']]]]),
            $this->pdDeal(2, ['affkey' => null]),
        ]);

        app(DealPuller::class)->importAll();

        $this->assertSame(0, Deal::count());
    }

    public function test_a_lost_deal_moves_to_lost_and_comes_back_when_reopened(): void
    {
        $this->signIn();
        $this->fake(open: [$this->pdDeal(1)]);
        app(DealPuller::class)->importAll();
        $deal = Deal::sole();

        $this->fake(single: [1 => $this->pdDeal(1, ['status' => 'lost'])]);
        app(DealPuller::class)->pull(1);
        $this->assertNotSoftDeleted($deal);
        $this->assertSame('lost', $deal->fresh()->stage);
        $this->assertDatabaseHas('portal_notifications', ['title' => 'Taqueria 1 moved to Does not qualify']);

        $this->get(route('portal.deals.index'))->assertOk()
            ->assertSeeInOrder(['<h2 id="col-lost">', 'Taqueria 1'], false)
            ->assertSeeInOrder(['DOES NOT QUALIFY', '<strong>1</strong>'], false);
        $this->get(route('portal.deals.index', ['deal' => $deal->id]))->assertOk()
            ->assertSee('This deal does not qualify.')->assertSee('Does not qualify since')->assertDontSee('Holdings LLC')->assertDontSee('deal-next is-waiting', false);

        $this->fake(single: [1 => $this->pdDeal(1, ['stage_id' => 92])]);
        app(DealPuller::class)->pull(1);
        $this->assertSame('app_signed', $deal->fresh()->stage);
    }

    public function test_lost_merchants_deals_come_in_on_the_lost_column_and_count_in_the_stats(): void
    {
        $this->signIn();
        $this->fake(
            open: [$this->pdDeal(1)],
            won: [$this->pdDeal(2, ['status' => 'won', 'won_time' => '2026-11-20 15:00:00'])],
            lost: [$this->pdDeal(3, ['status' => 'lost', 'lost_time' => '2026-11-25 15:00:00']), $this->pdDeal(4, ['status' => 'lost', 'pipeline_id' => 3])],
        );

        $this->assertEqualsCanonicalizing([1, 2, 3], app(DealPuller::class)->importAll());
        $lost = Deal::where('pipedrive_deal_id', 3)->sole();
        $this->assertSame(['lost', '2026-11-25'], [$lost->stage, $lost->stage_changed_at->toDateString()]);

        // All 3 · in progress 1 · won 1 · lost 1
        $this->get(route('portal.deals.index'))->assertOk()->assertSeeInOrder([
            'ALL DEALS', '<strong>3</strong>', 'IN PROGRESS', '<strong>1</strong>', 'WON · FUNDED', '<strong>1</strong>', 'DOES NOT QUALIFY', '<strong>1</strong>',
        ], false);

        // Lost and funded cards are not read again on every scheduled sync
        $this->assertSame(0, app(DealPuller::class)->pullOpen([1]));
    }

    public function test_a_portal_deal_that_is_lost_in_pipedrive_moves_to_lost_too(): void
    {
        $deal = $this->makeDeal($this->signIn());
        $deal->forceFill(['pipedrive_deal_id' => 55])->save();
        $this->fake(single: [55 => $this->pdDeal(55, ['status' => 'lost'])]);

        app(DealPuller::class)->pull(55);

        $this->assertSame('lost', $deal->fresh()->stage);
        $this->assertNotSoftDeleted($deal);
    }

    public function test_a_card_hidden_by_an_earlier_lost_comes_back_on_lost(): void
    {
        $deal = $this->makeDeal($this->signIn());
        $deal->forceFill(['pipedrive_deal_id' => 56])->save();
        $deal->delete();
        $this->fake(single: [56 => $this->pdDeal(56, ['status' => 'lost'])]);

        app(DealPuller::class)->pull(56);

        $this->assertNotSoftDeleted($deal);
        $this->assertSame('lost', $deal->fresh()->stage);
    }

    public function test_a_deal_deleted_for_good_in_pipedrive_leaves_the_board_and_the_sync_goes_on(): void
    {
        $account = $this->signIn();
        $gone = $this->makeDeal($account);
        $gone->forceFill(['pipedrive_deal_id' => 1116])->save();
        $next = $this->makeDeal($account);
        $next->forceFill(['pipedrive_deal_id' => 57])->save();
        $this->fake(single: [1116 => 404, 57 => $this->pdDeal(57, ['status' => 'lost'])]);

        $this->assertSame(2, app(DealPuller::class)->pullOpen());

        $this->assertSoftDeleted($gone);
        $this->assertSame('lost', $next->fresh()->stage, 'A lost deal moves to Lost; only the deleted one leaves');
    }

    public function test_any_change_to_the_deal_in_pipedrive_shows_on_the_card(): void
    {
        $this->signIn();
        $other = $this->makeAccount('otheraff', ['email' => 'mike@example.com']);
        $this->fake(won: [$this->pdDeal(4, ['status' => 'won', 'won_time' => '2026-11-20 15:00:00'])]);
        app(DealPuller::class)->importAll();
        $card = Deal::sole();

        // Renamed, new address, new owner, new commission, credited to another affiliate
        $this->fake(single: [4 => $this->pdDeal(4, [
            'status' => 'won', 'won_time' => '2026-11-20 15:00:00', 'title' => 'Taqueria Uno',
            'org_id' => ['name' => 'Uno Holdings LLC', 'value' => 704, 'address' => '9 Elm St, Bronx, NY'],
            'person_id' => ['name' => 'Ana Ruiz', 'value' => 900, 'email' => [['value' => 'ana@example.com', 'primary' => true]], 'phone' => [['value' => '718-555-0100', 'primary' => true]]],
            'affkey' => ['name' => 'Mike', 'value' => 502, 'email' => [['value' => 'mike@example.com', 'primary' => true]]],
            'commkey' => 2500,
        ])]);
        app(DealPuller::class)->pull(4);

        $card->refresh();
        $this->assertSame(['Taqueria Uno', '9 Elm St, Bronx, NY', 'Ana', 'Ruiz', 'ana@example.com', '7185550100', 900], [
            $card->business_name, $card->address, $card->owner_first_name, $card->owner_last_name, $card->owner_email, $card->owner_phone, (int) $card->pipedrive_person_id,
        ]);
        $this->assertSame($other->affiliate_id, $card->affiliate_id);
        $commission = Commission::where('pipedrive_deal_id', 4)->sole();
        $this->assertSame([2500.0, 'Taqueria Uno', $other->affiliate_id], [(float) $commission->amount, $commission->merchant_name, $commission->affiliate_id]);

        // Pipedrive leaving a value empty never wipes the card
        $this->fake(single: [4 => $this->pdDeal(4, ['status' => 'won', 'org_id' => null, 'person_id' => null, 'affkey' => null, 'title' => 'Taqueria Uno'])]);
        app(DealPuller::class)->pull(4);
        $this->assertSame(['9 Elm St, Bronx, NY', 'ana@example.com', $other->affiliate_id], [$card->fresh()->address, $card->fresh()->owner_email, $card->fresh()->affiliate_id]);
    }

    public function test_the_pipedrive_stages_per_column_are_hidden_from_affiliates(): void
    {
        $this->signIn();

        $this->get(route('portal.deals.index'))->assertOk()->assertDontSee('deals-col-map')->assertDontSee('Deal In (documents missing)');
    }

    public function test_each_column_names_its_pipedrive_stages_when_switched_on(): void
    {
        config(['affiliate-portal-pipedrive.show_stage_map' => true]);
        $this->signIn();

        $this->get(route('portal.deals.index'))->assertOk()->assertSeeInOrder([
            'Deal In (documents missing)', 'Deal In (documents in)', 'App Sent',
            'App Signed, Pitch, Agreements Out, Agreements Signed', 'Onboarding, Deployment', 'Finance', 'Funded, any Won deal',
        ]);
    }

    public function test_a_renamed_owner_in_pipedrive_shows_on_the_card(): void
    {
        $this->signIn();
        $this->fake(open: [$this->pdDeal(1)]);
        app(DealPuller::class)->importAll();
        $this->assertSame('Rosa', Deal::sole()->owner_first_name);

        // Only the person changed in Pipedrive: the webhook sends a person event
        $renamed = $this->pdDeal(1, ['person_id' => ['name' => 'Rosalind Diaz-Lee', 'value' => 801, 'email' => [['value' => 'rosa@example.com', 'primary' => true]]]]);
        $this->fake(single: [1 => $renamed]);
        config(['affiliate-portal-pipedrive.webhook.user' => 'pd', 'affiliate-portal-pipedrive.webhook.password' => 'secret']);

        $this->postJson(route('portal.webhooks.pipedrive'), ['meta' => ['entity' => 'person', 'action' => 'change'], 'data' => ['id' => 801]],
            ['Authorization' => 'Basic ' . base64_encode('pd:secret')])->assertOk();

        $this->assertSame(['Rosalind', 'Diaz-Lee'], [Deal::sole()->owner_first_name, Deal::sole()->owner_last_name]);
    }

    public function test_the_check_command_explains_missing_deals_without_changing_anything(): void
    {
        $this->signIn();
        $this->fake(won: [
            $this->pdDeal(4, ['status' => 'won']),
            $this->pdDeal(5, ['status' => 'won', 'affkey' => ['name' => 'Desh Singh', 'value' => 9, 'email' => [['value' => 'desh@example.com', 'primary' => true]]]]),
            $this->pdDeal(6, ['status' => 'won', 'affkey' => ['name' => 'No Mail', 'value' => 10, 'email' => []]]),
            $this->pdDeal(7, ['status' => 'won', 'affkey' => null]),
        ]);

        $this->artisan('portal:pipedrive-check', ['--list' => true])
            ->expectsOutputToContain('Merchants deals checked: 4 (won)')
            ->expectsOutputToContain('Desh Singh — desh@example.com')
            ->expectsOutputToContain('Affiliate person has no email in Pipedrive')
            ->expectsOutputToContain('No Affiliate set on the deal')
            ->expectsOutputToContain('Matched, card not made yet')
            ->assertSuccessful();

        $this->assertSame(0, Deal::count());
        Http::assertNotSent(fn(Request $r) => $r->method() !== 'GET');
    }

    public function test_a_commission_in_pipedrive_is_paid_with_its_rate_and_an_empty_one_is_upcoming(): void
    {
        $this->signIn();
        $this->fake(won: [
            $this->pdDeal(4, ['status' => 'won', 'won_time' => '2026-11-20 15:00:00', 'fundkey' => 80000, 'commkey' => 2000]),
            $this->pdDeal(5, ['status' => 'won', 'won_time' => '2026-11-21 15:00:00', 'fundkey' => 60000, 'commkey' => null]),
        ]);
        app(DealPuller::class)->importAll();

        $paid = Commission::where('pipedrive_deal_id', 4)->sole();
        $this->assertSame(['paid', '2.50'], [$paid->status, $paid->rate]);
        $upcoming = Commission::where('pipedrive_deal_id', 5)->sole();
        $this->assertSame(['upcoming', null, null], [$upcoming->status, $upcoming->rate, $upcoming->paid_at]);

        $this->get(route('portal.commissions'))->assertOk()->assertSeeInOrder(['Taqueria 4', '$80,000', '2.5%', '$2,000', 'Paid']);

        // The commission is set later: now paid, with its rate
        $this->fake(single: [5 => $this->pdDeal(5, ['status' => 'won', 'won_time' => '2026-11-21 15:00:00', 'fundkey' => 60000, 'commkey' => 1500])]);
        app(DealPuller::class)->pull(5);
        $this->assertSame(['paid', '2.50'], [$upcoming->fresh()->status, $upcoming->fresh()->rate]);
    }

    public function test_imported_deals_are_never_pushed_back(): void
    {
        $this->signIn();
        $this->fake(open: [$this->pdDeal(1)]);
        app(DealPuller::class)->importAll();
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake();

        app(DealPusher::class)->push(Deal::sole());

        Http::assertNothingSent();
    }

    public function test_a_link_lead_and_the_imported_deal_become_one_card(): void
    {
        $account = $this->signIn();
        $lead = Lead::create([
            'affiliate_id' => $account->affiliate_id, 'deal_folder' => 'x', 'owner_name' => 'Rosa Diaz', 'business_name' => 'Taqueria 1',
            'email' => 'rosa@example.com', 'phone' => '6465550123', 'status' => 'processing', 'stage' => 'upload',
        ]);

        // The lead's card is made first, then the Pipedrive sync finds the same deal
        app(LeadDeals::class)->importFor($account->affiliate_id);
        $this->fake(open: [$this->pdDeal(1)]);
        app(DealPuller::class)->importAll();
        $this->assertSame(2, Deal::count());

        Lead::track($lead->id, ['pipedrive_deal_id' => 1]);
        app(LeadDeals::class)->importAll();

        $card = Deal::sole();
        $this->assertSame(1, (int) $card->pipedrive_deal_id);
        $this->assertSame($lead->id, (int) $card->lead_id);
    }

    public function test_a_lead_whose_deal_was_imported_first_claims_that_card(): void
    {
        $account = $this->signIn();
        $this->fake(open: [$this->pdDeal(1)]);
        app(DealPuller::class)->importAll();

        $lead = Lead::create([
            'affiliate_id' => $account->affiliate_id, 'deal_folder' => 'x', 'owner_name' => 'Rosa Diaz', 'business_name' => 'Taqueria 1',
            'email' => 'rosa@example.com', 'phone' => '6465550123', 'status' => 'completed', 'stage' => 'done', 'pipedrive_deal_id' => 1,
        ]);
        app(LeadDeals::class)->importFor($account->affiliate_id);

        $this->assertSame($lead->id, (int) Deal::sole()->lead_id);
    }
}
