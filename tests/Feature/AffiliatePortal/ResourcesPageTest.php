<?php

namespace Tests\Feature\AffiliatePortal;

class ResourcesPageTest extends PortalTestCase
{
    public function test_cards_without_a_link_show_coming_soon(): void
    {
        config(['affiliate-portal-resources' => [], 'services.landing.video_url' => null]);
        $account = $this->signIn();

        $html = $this->get(route('portal.resources'))
            ->assertOk()
            ->assertSeeInOrder(['INTRODUCE DPS', 'Intro message templates', 'SUBMIT BETTER DEALS', 'Who qualifies', 'PROGRAM', 'Merchant Program Terms and Conditions'])
            ->assertSee('Version ' . config('affiliate-portal.agreement_version'))
            ->assertSee('data-copy="' . $account->affiliate->landingLink() . '"', false)
            ->assertSee('href="' . route('portal.resources') . '"', false)
            ->getContent();

        // 8 linked documents plus the video (no video set up) wait for content
        $this->assertSame(9, substr_count($html, 'Coming soon'));
    }

    public function test_configured_links_and_the_video_turn_into_buttons(): void
    {
        config([
            'affiliate-portal-resources.one_pager' => 'https://docs.example.com/one-pager.pdf',
            'affiliate-portal-resources.who_qualifies' => 'javascript:alert(1)',
            'services.landing.video_url' => 'https://youtu.be/abc',
        ]);
        $account = $this->signIn();

        $this->get(route('portal.resources'))
            ->assertSee('href="https://docs.example.com/one-pager.pdf"', false)
            ->assertSee('href="' . $account->affiliate->landingLink() . '"', false)
            ->assertSee('Watch')
            ->assertDontSee('javascript:alert', false);
    }
}
