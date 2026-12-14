<?php

namespace Tests\Feature\AffiliatePortal;

/** The portal sidebar collapses to icons; each icon keeps its name as a tooltip. */
class PortalSidebarTest extends PortalTestCase
{
    public function test_the_sidebar_has_a_collapse_button_and_named_icons(): void
    {
        $this->signIn();

        $this->get(route('portal.deals.index'))->assertOk()
            ->assertSee('id="portalCollapse"', false)
            ->assertSee('aria-label="Collapse sidebar"', false)
            ->assertSee("localStorage.getItem('dps-portal-sidebar')", false)
            ->assertSee('title="My deals"', false)
            ->assertSee('title="Submit a Referral"', false)
            ->assertSee('<span>Submit a Referral</span>', false);
    }
}
