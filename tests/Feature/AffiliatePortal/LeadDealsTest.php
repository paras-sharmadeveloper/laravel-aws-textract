<?php

namespace Tests\Feature\AffiliatePortal;

use App\Jobs\AffiliatePortal\SyncDealToPipedrive;
use App\Models\AffiliatePortal\Deal;
use App\Models\Lead;
use App\Services\AffiliatePortal\LeadDeals;
use App\Services\AffiliatePortal\Pipedrive\DealPusher;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

/** Leads sent through the affiliate's link (old upload form) show on My deals. */
class LeadDealsTest extends PortalTestCase
{
    private function lead(int $affiliateId, array $attributes = []): Lead
    {
        return Lead::create($attributes + [
            'affiliate_id' => $affiliateId,
            'deal_folder' => '6465550199_abcd',
            'owner_name' => 'Maria del Carmen Lopez',
            'business_name' => 'Lopez Taqueria',
            'email' => 'maria@example.com',
            'phone' => '6465550199',
            'locations' => 2,
            'new_location' => false,
            'status' => 'processing',
            'stage' => 'upload',
        ]);
    }

    public function test_a_link_lead_shows_on_my_deals_in_docs_in(): void
    {
        $account = $this->signIn();
        $lead = $this->lead($account->affiliate_id);

        $this->get(route('portal.deals.index'))->assertOk()->assertSee('Lopez Taqueria')->assertSee('Maria del Carmen Lopez');

        $deal = Deal::where('lead_id', $lead->id)->firstOrFail();
        $this->assertSame($account->affiliate_id, $deal->affiliate_id);
        $this->assertSame('docs_in', $deal->stage);
        $this->assertSame(LeadDeals::SOURCE, $deal->source);
        $this->assertSame(['Maria', 'del Carmen Lopez'], [$deal->owner_first_name, $deal->owner_last_name]);
        $this->assertSame(2, (int) $deal->locations);
        $this->assertEquals(['referred', 'docs_in'], $deal->events()->orderBy('id')->pluck('stage')->all());

        $this->get(route('portal.deals.index', ['deal' => $deal->id]))->assertOk()->assertSee('All required documents received');
    }

    public function test_import_runs_once_per_lead_and_skips_other_affiliates_and_removed_deals(): void
    {
        $account = $this->signIn();
        $other = $this->makeAccount('otheraff');
        $mine = $this->lead($account->affiliate_id);
        $this->lead($other->affiliate_id, ['business_name' => 'Someone Else Diner']);
        $this->lead($account->affiliate_id, ['business_name' => 'Gone Bakery'])->delete();

        $this->get(route('portal.deals.index'))->assertOk()->assertDontSee('Someone Else Diner')->assertDontSee('Gone Bakery');
        $this->get(route('portal.deals.index'))->assertOk();
        $this->assertSame(1, Deal::where('affiliate_id', $account->affiliate_id)->count());

        // A deal the affiliate's lead made is not brought back once removed
        Deal::where('lead_id', $mine->id)->first()->delete();
        $this->assertSame(0, app(LeadDeals::class)->importFor($account->affiliate_id));
    }

    public function test_the_pipedrive_deal_from_the_lead_flow_is_linked_and_never_pushed_again(): void
    {
        Queue::fake();
        Http::fake();
        $account = $this->signIn();
        $lead = $this->lead($account->affiliate_id);

        $this->get(route('portal.deals.index'))->assertOk();
        $deal = Deal::where('lead_id', $lead->id)->firstOrFail();
        $this->assertNull($deal->pipedrive_deal_id);

        // The lead flow creates the Pipedrive deal a few minutes later
        Lead::track($lead->id, ['pipedrive_deal_id' => 4242]);
        app(LeadDeals::class)->importAll();
        $this->assertSame(4242, (int) $deal->fresh()->pipedrive_deal_id);

        app(DealPusher::class)->push($deal->fresh());
        Http::assertNothingSent();
        Queue::assertNotPushed(SyncDealToPipedrive::class);
    }

    public function test_leads_without_an_affiliate_are_not_imported(): void
    {
        $this->lead(0, ['affiliate_id' => null]);

        $this->assertSame(0, app(LeadDeals::class)->importAll());
        $this->assertSame(0, Deal::count());
    }
}
