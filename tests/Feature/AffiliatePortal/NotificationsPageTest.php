<?php

namespace Tests\Feature\AffiliatePortal;

use App\Models\AffiliatePortal\PortalNotification;

class NotificationsPageTest extends PortalTestCase
{
    public function test_list_with_statuses_and_actions(): void
    {
        $account = $this->signIn();
        $deal = $this->makeDeal($account);
        $a = $account->affiliate_id;
        PortalNotification::create(['affiliate_id' => $a, 'title' => 'Old news', 'body' => 'Already seen.', 'read_at' => now()]);
        PortalNotification::create(['affiliate_id' => $a, 'title' => 'Fresh update', 'body' => 'Something new.']);
        $waiting = PortalNotification::create(['affiliate_id' => $a, 'portal_deal_id' => $deal->id, 'title' => 'Docs needed', 'body' => 'Upload the rest.', 'waiting_on_you' => true]);
        PortalNotification::create(['affiliate_id' => $this->makeAccount('other')->affiliate_id, 'title' => 'Not mine']);

        $this->get(route('portal.notifications'))
            ->assertOk()
            ->assertSeeInOrder(['Docs needed', 'Waiting on you', 'Fresh update', 'Unread', 'Old news', 'Read'])
            ->assertSee('All · 3')->assertSee('Unread · 2')->assertSee('Waiting on you · 1')
            ->assertSee(route('portal.deals.index', ['deal' => $deal->id]))
            ->assertSee(route('portal.notifications.read', $waiting->id))
            ->assertSee(route('portal.notifications.destroy', $waiting->id))
            ->assertDontSee('Not mine');
    }

    public function test_filters_search_and_actions(): void
    {
        $a = $this->signIn()->affiliate_id;
        $one = PortalNotification::create(['affiliate_id' => $a, 'title' => 'Bella Notte docs', 'waiting_on_you' => true]);
        PortalNotification::create(['affiliate_id' => $a, 'title' => 'Casa Lupita funded', 'read_at' => now()]);

        $this->get(route('portal.notifications', ['filter' => 'unread']))->assertSee('Bella Notte docs')->assertDontSee('Casa Lupita funded');
        $this->get(route('portal.notifications', ['q' => 'casa']))->assertSee('Casa Lupita funded')->assertDontSee('Bella Notte docs');
        $this->get(route('portal.notifications', ['q' => 'zzz']))->assertSee('No notifications match.');

        $this->from(route('portal.notifications'))->post(route('portal.notifications.read', $one->id))->assertRedirect(route('portal.notifications'));
        $this->assertNotNull($one->fresh()->read_at);

        $this->get(route('portal.notifications'))->assertSee('Mark all read</button>', false)->assertSee('disabled>', false);

        $this->from(route('portal.notifications'))->delete(route('portal.notifications.destroy', $one->id));
        $this->assertNull($one->fresh());
    }

    public function test_empty_state_and_sidebar_link(): void
    {
        $this->signIn();

        $this->get(route('portal.notifications'))
            ->assertOk()
            ->assertSee('No notifications yet.')
            ->assertSee('href="' . route('portal.notifications') . '"', false);
    }
}
