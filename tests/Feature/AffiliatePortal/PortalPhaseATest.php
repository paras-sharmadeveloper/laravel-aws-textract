<?php

namespace Tests\Feature\AffiliatePortal;

use App\Mail\LeadSubmittedMail;
use App\Models\AffiliatePortal\PortalNotification;
use App\Services\AffiliatePortal\DealService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

class PortalPhaseATest extends PortalTestCase
{
    public function test_support_request_is_emailed_to_the_team_with_affiliate_details_and_screenshot(): void
    {
        Mail::fake();
        Storage::fake('local');
        $account = $this->signIn();
        $deal = $this->makeDeal($account);

        $this->post(route('portal.support.store'), [
            'category' => 'Deal status', 'deal_id' => $deal->id, 'message' => 'Where is it?',
            'screenshot' => UploadedFile::fake()->image('s.png'),
        ])->assertRedirect(route('portal.support'))->assertSessionHas('success');

        Mail::assertSent(LeadSubmittedMail::class, function (LeadSubmittedMail $m) use ($deal) {
            return $m->hasTo('teams@dpspayments.com')
                && $m->hasReplyTo('janedoe@example.com')
                && str_contains($m->bodyText, "AFFILIATE\nName: Jane Doe")
                && str_contains($m->bodyText, 'Email: janedoe@example.com')
                && str_contains($m->bodyText, 'Related deal: ' . $deal->business_name)
                && str_contains($m->bodyText, 'Where is it?')
                && count($m->diskAttachments) === 1;
        });
    }

    public function test_support_is_rate_limited(): void
    {
        Mail::fake();
        $this->signIn();

        foreach (range(1, 20) as $i) {
            $this->post(route('portal.support.store'), ['category' => 'Other', 'message' => "Note {$i}"]);
        }
        $this->post(route('portal.support.store'), ['category' => 'Other', 'message' => 'One too many'])->assertStatus(429);
    }

    public function test_deal_saved_without_documents_adds_one_pending_notification_until_docs_are_in(): void
    {
        $account = $this->signIn();
        $deal = $this->makeDeal($account);

        $this->post(route('portal.deals.method', $deal), ['method' => 'later'])->assertRedirect();
        $this->post(route('portal.deals.method', $deal), ['method' => 'later']);

        $pending = PortalNotification::where('portal_deal_id', $deal->id)->get();
        $this->assertCount(1, $pending);
        $this->assertTrue($pending[0]->waiting_on_you);
        $this->assertSame('Documents needed for Harbor Street Grill', $pending[0]->title);

        app(DealService::class)->moveTo($deal->fresh(), 'docs_in');
        $this->assertFalse($pending[0]->fresh()->waiting_on_you);
    }

    public function test_upload_now_adds_no_pending_notification(): void
    {
        $deal = $this->makeDeal($this->signIn());

        $this->post(route('portal.deals.method', $deal), ['method' => 'now'])->assertRedirect(route('portal.deals.upload', $deal));
        $this->assertSame(0, PortalNotification::count());
    }

    public function test_book_a_call_shows_a_loading_state(): void
    {
        config(['affiliate-portal.scheduler_url' => 'https://dpspayments.pipedrive.com/scheduler/abc/call']);
        $this->signIn();

        $this->get(route('portal.calls.show'))->assertSee('Loading the calendar', false)->assertSee('aria-busy="true"', false);
    }
}
