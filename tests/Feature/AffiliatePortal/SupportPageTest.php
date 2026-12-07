<?php

namespace Tests\Feature\AffiliatePortal;

use App\Models\AffiliatePortal\SupportTicket;

class SupportPageTest extends PortalTestCase
{
    public function test_form_lists_categories_and_only_the_affiliates_deals(): void
    {
        $account = $this->signIn();
        $deal = $this->makeDeal($account);
        $this->makeDeal($this->makeAccount('other'), ['business_name' => 'Someone Else Diner']);

        $this->get(route('portal.support', ['deal' => $deal->id]))
            ->assertOk()
            ->assertSee('Request support')
            ->assertSeeInOrder(SupportTicket::CATEGORIES)
            ->assertSee('<option value="' . $deal->id . '" selected>', false)
            ->assertDontSee('Someone Else Diner')
            ->assertSee('enctype="multipart/form-data"', false)
            ->assertSee(route('portal.calls.show'))
            ->assertSee('href="' . route('portal.support') . '"', false);
    }

    public function test_errors_keep_the_message_and_success_flashes(): void
    {
        $this->signIn();

        $this->from(route('portal.support'))->post(route('portal.support.store'), ['category' => '', 'message' => 'Half written note']);
        $this->get(route('portal.support'))
            ->assertSee('Half written note')
            ->assertSee('17 / 5000')
            ->assertSee('aria-describedby=categoryError', false);

        $this->post(route('portal.support.store'), ['category' => 'Other', 'message' => 'Hello'])->assertRedirect(route('portal.support'));
        $this->get(route('portal.support'))->assertSee('Message sent.');
    }

    public function test_placeholder_rep_name_is_not_shown(): void
    {
        config(['affiliate-portal.rep.name' => '[Rep Name]']);
        $this->signIn();

        $this->get(route('portal.support'))->assertSee('Talk to your DPS rep')->assertDontSee('Talk to [Rep');
    }
}
