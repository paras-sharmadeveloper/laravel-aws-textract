<?php

namespace Tests\Feature\AffiliatePortal;

class BookCallPageTest extends PortalTestCase
{
    private const URL = 'https://dpspayments.pipedrive.com/scheduler/abc123/funding-program';

    public function test_pipedrive_scheduler_is_embedded(): void
    {
        config(['affiliate-portal.scheduler_url' => self::URL, 'affiliate-portal.rep' => ['name' => 'Desh Patel', 'email' => 'desh@example.com', 'phone' => '(646) 825-4477']]);
        $this->signIn();

        $this->get(route('portal.calls.show'))
            ->assertOk()
            ->assertSee('Book a call')
            ->assertSee('YOUR DPS ACCOUNT EXECUTIVE')
            ->assertSee('Desh Patel')
            ->assertSee('Email Desh')
            ->assertSee('href="tel:6468254477"', false)
            ->assertSee('<iframe src="' . self::URL . '"', false)
            ->assertSee('href="' . route('portal.calls.show') . '"', false);
    }

    public function test_without_a_link_the_page_points_to_the_rep(): void
    {
        config(['affiliate-portal.scheduler_url' => null, 'affiliate-portal.rep.name' => '[Rep Name]']);
        $this->signIn();

        $this->get(route('portal.calls.show'))
            ->assertOk()
            ->assertSee('Email us')
            ->assertDontSee('Email [Rep')
            ->assertSee('Online booking is not set up yet.')
            ->assertDontSee('<iframe', false);
    }

    public function test_only_pipedrive_https_links_are_embedded(): void
    {
        $this->signIn();

        foreach (['http://dpspayments.pipedrive.com/scheduler/x', 'https://evil.example.com/scheduler/x', 'https://pipedrive.com.evil.io/x', 'javascript:alert(1)'] as $url) {
            config(['affiliate-portal.scheduler_url' => $url]);
            $this->get(route('portal.calls.show'))->assertDontSee('<iframe', false)->assertSee('Online booking is not set up yet.');
        }
    }
}
