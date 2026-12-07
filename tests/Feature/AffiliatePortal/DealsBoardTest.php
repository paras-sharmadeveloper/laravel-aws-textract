<?php

namespace Tests\Feature\AffiliatePortal;

use App\Services\AffiliatePortal\DealService;

class DealsBoardTest extends PortalTestCase
{
    public function test_board_shows_every_stage_with_the_affiliates_deals(): void
    {
        $account = $this->signIn();
        $referred = $this->makeDeal($account);
        $signed = $this->makeDeal($account, ['business_name' => 'Casa Lupita']);
        app(DealService::class)->moveTo($signed, 'app_signed');
        $this->makeDeal($this->makeAccount('other'), ['business_name' => 'Not Mine Bistro']);

        $this->get(route('portal.deals.index'))
            ->assertOk()
            ->assertSeeInOrder(['Referred', 'Docs In', 'App Out', 'App Signed', 'Onboarding', 'Funding Queue', 'Funded'])
            ->assertSee('Harbor Street Grill')->assertSee('Casa Lupita')
            ->assertDontSee('Not Mine Bistro')
            ->assertSee('WAITING ON YOU')
            ->assertSee('0 of 7')
            ->assertSee('janedoe')
            ->assertSee(route('portal.deals.index', ['deal' => $referred->id]), false)
            ->assertDontSee('id="dealPanel"', false);
    }

    public function test_search_filters_the_cards(): void
    {
        $account = $this->signIn();
        $this->makeDeal($account);
        $this->makeDeal($account, ['business_name' => 'Casa Lupita']);

        $this->get(route('portal.deals.index', ['q' => 'lupita']))
            ->assertOk()->assertSee('Casa Lupita')->assertDontSee('Harbor Street Grill');
    }

    public function test_panel_shows_documents_next_step_and_timeline(): void
    {
        $account = $this->signIn();
        $deal = $this->makeDeal($account);

        $this->get(route('portal.deals.index', ['deal' => $deal->id]))
            ->assertOk()
            ->assertSee('id="dealPanel"', false)
            ->assertSee('REQUIRED DOCUMENTS')
            ->assertSee('0 of 7 uploaded')
            ->assertSee('No documents yet. Upload them, or send the owner a secure upload link.')
            ->assertSee('Send owner a link')
            ->assertSee('aria-current="step"', false)
            ->assertSee('YOUR DPS CONTACT');
    }

    public function test_panel_after_documents_shows_what_happens_next(): void
    {
        $account = $this->signIn();
        $deal = $this->makeDeal($account);
        app(DealService::class)->moveTo($deal, 'onboarding');

        $this->get(route('portal.deals.index', ['deal' => $deal->id]))
            ->assertOk()
            ->assertSee('WHAT HAPPENS NEXT')
            ->assertSee('All required documents received')
            ->assertDontSee('REQUIRED DOCUMENTS');
    }

    public function test_another_affiliates_deal_does_not_open(): void
    {
        $deal = $this->makeDeal($this->makeAccount('other'), ['business_name' => 'Not Mine Bistro']);
        $this->signIn();

        $this->get(route('portal.deals.index', ['deal' => $deal->id]))
            ->assertOk()->assertDontSee('Not Mine Bistro')->assertDontSee('id="dealPanel"', false);
    }

    public function test_empty_board(): void
    {
        $this->signIn();

        $this->get(route('portal.deals.index'))->assertOk()->assertSee('No deals here yet')->assertSee('No deals yet.');
    }
}
