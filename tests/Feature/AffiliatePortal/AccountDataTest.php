<?php

namespace Tests\Feature\AffiliatePortal;

use App\Models\AffiliatePortal\Commission;
use App\Models\AffiliatePortal\PortalNotification;
use App\Models\AffiliatePortal\SupportTicket;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

class AccountDataTest extends PortalTestCase
{
    public function test_commission_export_only_has_the_affiliates_rows(): void
    {
        $mine = $this->signIn();
        $other = $this->makeAccount('other');
        $row = ['funded_at' => '2026-11-06', 'funded_amount' => 50000, 'rate' => 2, 'amount' => 1000, 'status' => 'paid'];
        Commission::create($row + ['affiliate_id' => $mine->affiliate_id, 'merchant_name' => '=HYPERLINK("x")']);
        Commission::create($row + ['affiliate_id' => $other->affiliate_id, 'merchant_name' => 'Not Mine']);

        $csv = $this->get(route('portal.commissions.export'))->assertOk()->streamedContent();

        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringNotContainsString('Not Mine', $csv);
    }

    public function test_notifications_are_scoped(): void
    {
        $mine = $this->signIn();
        $theirs = PortalNotification::create(['affiliate_id' => $this->makeAccount('other')->affiliate_id, 'title' => 'x']);
        PortalNotification::create(['affiliate_id' => $mine->affiliate_id, 'title' => 'y']);

        $this->post(route('portal.notifications.read', $theirs))->assertNotFound();
        $this->delete(route('portal.notifications.destroy', $theirs))->assertNotFound();

        $this->post(route('portal.notifications.read-all'));
        $this->assertNull($theirs->fresh()->read_at);
        $this->assertSame(0, PortalNotification::where('affiliate_id', $mine->affiliate_id)->unread()->count());
    }

    public function test_support_ticket_with_screenshot(): void
    {
        Storage::fake('local');
        $account = $this->signIn();
        $deal = $this->makeDeal($account);

        $this->post(route('portal.support.store'), [
            'category' => 'Deal status', 'deal_id' => $deal->id, 'message' => 'Where is it?',
            'screenshot' => UploadedFile::fake()->image('s.png'),
        ])->assertRedirect(route('portal.support'));

        $ticket = SupportTicket::firstOrFail();
        $this->assertSame($deal->id, $ticket->portal_deal_id);
        Storage::disk('local')->assertExists($ticket->attachment_path);

        $foreign = $this->makeDeal($this->makeAccount('other'));
        $this->post(route('portal.support.store'), ['category' => 'Other', 'deal_id' => $foreign->id, 'message' => 'x'])->assertNotFound();
        $this->post(route('portal.support.store'), ['category' => 'Bogus', 'message' => ''])->assertSessionHasErrors(['category', 'message']);
    }

    public function test_profile_updates(): void
    {
        $account = $this->signIn();

        $this->put(route('portal.profile.contact'), ['first_name' => 'Janet', 'last_name' => 'Doe Smith', 'phone' => '(646) 555-0101'])->assertSessionHas('success');
        $this->assertSame('Janet Doe Smith', $account->affiliate->fresh()->name);

        $this->put(route('portal.profile.password'), ['current_password' => 'wrong', 'password' => 'New-Pass-123', 'password_confirmation' => 'New-Pass-123'])
            ->assertSessionHasErrors('current_password');
        $this->put(route('portal.profile.password'), ['current_password' => 'Secret-Pass-1', 'password' => 'New-Pass-123', 'password_confirmation' => 'New-Pass-123']);
        $this->assertTrue(Hash::check('New-Pass-123', $account->fresh()->password));

        $this->put(route('portal.profile.business'), ['company' => 'Doe Capital', 'city_state' => 'Brooklyn, NY', 'business_role' => 'MCA broker', 'owner_count' => '10–25'])
            ->assertSessionHas('success');
        $this->assertSame('Doe Capital', $account->fresh()->company);
    }

    public function test_email_change_needs_the_signed_confirmation_link(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        $account = $this->signIn();

        $this->post(route('portal.profile.email'), ['email' => 'new@example.com'])->assertSessionHas('success');
        $this->assertSame('janedoe@example.com', $account->affiliate->fresh()->email);

        $url = \Illuminate\Support\Facades\URL::temporarySignedRoute('portal.profile.email.confirm', now()->addDay(), ['account' => $account->id, 'email' => 'new@example.com']);
        $this->get($url)->assertRedirect(route('portal.profile'));
        $this->assertSame('new@example.com', $account->affiliate->fresh()->email);

        $this->get(route('portal.profile.email.confirm', ['account' => $account->id, 'email' => 'x@example.com']))->assertForbidden();
    }
}
