<?php

namespace Tests\Feature\AffiliatePortal;

use App\Models\AffiliatePortal\Commission;

class CommissionsPageTest extends PortalTestCase
{
    private function row(int $affiliateId, array $data = []): Commission
    {
        return Commission::create($data + [
            'affiliate_id' => $affiliateId, 'merchant_name' => 'Harbor Street Grill', 'business_type' => 'Initial',
            'funded_at' => '2026-11-12', 'funded_amount' => 150000, 'rate' => 10, 'amount' => 15000, 'status' => 'paid', 'paid_at' => '2026-11-20',
        ]);
    }

    public function test_totals_and_history(): void
    {
        $account = $this->signIn();
        $this->row($account->affiliate_id);
        $this->row($account->affiliate_id, ['merchant_name' => 'Blue Fin Sushi', 'funded_at' => '2026-12-02', 'funded_amount' => 40000, 'rate' => 2.5, 'amount' => 1000, 'status' => 'upcoming', 'paid_at' => null]);
        $this->row($this->makeAccount('other')->affiliate_id, ['merchant_name' => 'Not Mine']);

        $this->get(route('portal.commissions'))
            ->assertOk()
            ->assertSeeInOrder(['PAID', '$15,000', 'Since Nov 20, 2026', 'PENDING', '$1,000', 'From 1 deal', 'FUNDED DEALS', '2', '$190,000 total funded', 'AVERAGE PER DEAL', '$8,000', 'Across 2 deals'])
            ->assertSeeInOrder(['Dec 2, 2026', 'Blue Fin Sushi', '2.5%', 'Upcoming', 'Nov 12, 2026', 'Harbor Street Grill', '10%', 'Paid'])
            ->assertSee('All statuses · 2')
            ->assertDontSee('Not Mine');
    }

    public function test_search_and_status_filter_carry_into_the_export_link(): void
    {
        $account = $this->signIn();
        $this->row($account->affiliate_id);
        $this->row($account->affiliate_id, ['merchant_name' => 'Blue Fin Sushi', 'status' => 'upcoming', 'paid_at' => null]);

        $this->get(route('portal.commissions', ['status' => 'upcoming']))
            ->assertSee('Blue Fin Sushi')->assertDontSee('Harbor Street Grill')
            ->assertSee('<option value="upcoming" selected>', false)
            ->assertSee(route('portal.commissions.export', ['status' => 'upcoming']), false);

        $this->get(route('portal.commissions', ['q' => 'harbor']))->assertSee('Harbor Street Grill')->assertDontSee('Blue Fin Sushi');
        $this->get(route('portal.commissions', ['q' => 'nothing']))->assertSee('No commissions match.');
    }

    public function test_empty_state_and_sidebar_link(): void
    {
        $this->signIn();

        $this->get(route('portal.commissions'))
            ->assertOk()
            ->assertSee('No commissions yet.')
            ->assertSee('Nothing paid yet')
            ->assertSee('href="' . route('portal.commissions') . '"', false);
    }
}
