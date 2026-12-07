<?php

namespace Tests\Feature\AffiliatePortal;

use App\Models\AffiliatePortal\Deal;
use App\Models\AffiliatePortal\PortalNotification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

class DealTest extends PortalTestCase
{
    private function payload(array $overrides = []): array
    {
        return $overrides + [
            'business_name' => 'Casa Lupita', 'address' => '9 Main St, Brooklyn, NY', 'business_type' => 'Full-service restaurant',
            'locations' => 2, 'owner_first_name' => 'Ana', 'owner_last_name' => 'Ruiz', 'owner_phone' => '+1 (646) 555-0123',
            'owner_email' => 'ana@example.com', 'card_sales_50k' => '1', 'notes' => 'Call after 3pm',
        ];
    }

    public function test_affiliate_submits_a_deal_entered_manually(): void
    {
        $account = $this->signIn();

        $response = $this->post(route('portal.deals.store'), $this->payload());

        $deal = Deal::firstOrFail();
        $response->assertRedirect(route('portal.deals.documents', $deal));
        $this->assertSame($account->affiliate_id, $deal->affiliate_id);
        $this->assertSame('referred', $deal->stage);
        $this->assertSame('6465550123', $deal->owner_phone);
        $this->assertTrue($deal->card_sales_50k);
        $this->assertFalse($deal->open_to_switch);
        $this->assertSame(['referred'], $deal->events()->pluck('stage')->all());
    }

    public function test_validation_errors(): void
    {
        $this->signIn();

        $this->post(route('portal.deals.store'), $this->payload(['owner_phone' => '123', 'owner_email' => 'bad', 'business_type' => 'Spa', 'locations' => 0]))
            ->assertSessionHasErrors(['owner_phone', 'owner_email', 'business_type', 'locations']);
    }

    public function test_picked_place_uses_the_servers_copy_and_blocks_duplicates(): void
    {
        $this->signIn();
        Cache::put('portal-place:abc', ['place_id' => 'abc', 'name' => 'Bella Notte Trattoria', 'address' => '5 Court St, Brooklyn, NY',
            'rating' => 4.6, 'types' => ['restaurant'], 'type_label' => 'Italian restaurant', 'is_funded_type' => true], now()->addHour());

        $this->post(route('portal.deals.store'), $this->payload(['place_id' => 'abc', 'business_name' => 'Fake']))->assertRedirect();
        $deal = Deal::firstOrFail();
        $this->assertSame('Bella Notte Trattoria', $deal->business_name);
        $this->assertSame(4.6, $deal->google_rating);

        // Another affiliate cannot send the same business
        $this->signIn($this->makeAccount('other'));
        $this->post(route('portal.deals.store'), $this->payload(['place_id' => 'abc']))->assertSessionHasErrors('business_name');

        // A place id the server never returned is refused
        $this->post(route('portal.deals.store'), $this->payload(['place_id' => 'made-up']))->assertSessionHasErrors('business_name');
    }

    public function test_affiliate_cannot_touch_another_affiliates_deal(): void
    {
        Storage::fake('local');
        $theirs = $this->makeDeal($this->makeAccount('owner1'));
        $this->signIn($this->makeAccount('intruder'));

        $this->postJson(route('portal.deals.files.store', $theirs), ['category' => 'owner_id', 'file' => UploadedFile::fake()->create('id.pdf', 100, 'application/pdf')])
            ->assertNotFound();
        $this->post(route('portal.deals.submit', $theirs))->assertNotFound();
        $this->post(route('portal.deals.resend', $theirs))->assertNotFound();
        $this->post(route('portal.deals.method', $theirs), ['method' => 'later'])->assertNotFound();
        $this->assertSame(0, $theirs->documents()->count());
    }

    public function test_upload_limits_type_and_size(): void
    {
        Storage::fake('local');
        $deal = $this->makeDeal($account = $this->signIn());

        $this->postJson(route('portal.deals.files.store', $deal), ['category' => 'bank', 'file' => UploadedFile::fake()->create('x.exe', 10)])
            ->assertStatus(422)->assertJsonValidationErrors('file');
        $this->postJson(route('portal.deals.files.store', $deal), ['category' => 'bank', 'file' => UploadedFile::fake()->create('big.pdf', 10241, 'application/pdf')])
            ->assertStatus(422)->assertJsonPath('errors.file.0', 'Too large · max 10MB');
        $this->postJson(route('portal.deals.files.store', $deal), ['category' => 'nope', 'file' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')])
            ->assertStatus(422)->assertJsonValidationErrors('category');

        $this->postJson(route('portal.deals.files.store', $deal), ['category' => 'bank', 'file' => UploadedFile::fake()->create('sep.pdf', 1400, 'application/pdf')])
            ->assertCreated()
            ->assertJsonPath('progress.uploaded', 1)
            ->assertJsonPath('progress.total', 7);

        $doc = $deal->documents()->firstOrFail();
        Storage::disk('local')->assertExists($doc->path);

        $this->deleteJson(route('portal.deals.files.destroy', [$deal, $doc]))->assertOk()->assertJsonPath('progress.uploaded', 0);
        Storage::disk('local')->assertMissing($doc->path);
    }

    public function test_submit_unlocks_at_seven_of_seven_and_moves_to_docs_in(): void
    {
        Storage::fake('local');
        $deal = $this->makeDeal($account = $this->signIn());

        $this->post(route('portal.deals.submit', $deal))->assertSessionHasErrors('documents');

        $files = ['owner_id' => 1, 'bank' => 3, 'processing' => 3];
        foreach ($files as $category => $n) {
            foreach (range(1, $n) as $i) {
                $this->postJson(route('portal.deals.files.store', $deal), ['category' => $category, 'file' => UploadedFile::fake()->create("{$category}{$i}.pdf", 50, 'application/pdf')])->assertCreated();
            }
        }

        $this->post(route('portal.deals.submit', $deal))->assertRedirect(route('portal.deals.index', ['deal' => $deal->id]));
        $this->assertSame('docs_in', $deal->fresh()->stage);
        $this->assertSame(['referred', 'docs_in'], $deal->events()->pluck('stage')->all());
        $this->assertSame(1, PortalNotification::where('affiliate_id', $account->affiliate_id)->count());
    }

    public function test_new_location_needs_id_and_projections_only(): void
    {
        $deal = $this->makeDeal($this->signIn());

        $this->putJson(route('portal.deals.new-location', $deal), ['new_location' => true])
            ->assertOk()->assertJsonPath('total', 2);
    }

    public function test_send_owner_link_emails_a_working_token(): void
    {
        Mail::fake();
        Storage::fake('local');
        $deal = $this->makeDeal($this->signIn());

        $this->post(route('portal.deals.method', $deal), ['method' => 'link', 'owner_phone' => '6465550111', 'owner_email' => 'new@example.com'])
            ->assertRedirect(route('portal.deals.index', ['deal' => $deal->id]))
            ->assertSessionHas('success');

        $deal->refresh();
        $this->assertSame('link', $deal->documents_method);
        $this->assertSame('new@example.com', $deal->owner_email);
        $this->assertNotNull($deal->owner_link_sent_at);
        Mail::assertSent(\App\Mail\LeadSubmittedMail::class, fn($m) => $m->hasTo('new@example.com'));

        // The stored value is only a hash; the raw token is in the email
        preg_match('#/u/([A-Za-z0-9]{40})#', Mail::sent(\App\Mail\LeadSubmittedMail::class)->first()->bodyText, $m);
        $token = $m[1];
        $this->assertSame(hash('sha256', $token), $deal->owner_link_token);

        $this->postJson(route('portal.owner.files.store', $token), ['category' => 'owner_id', 'file' => UploadedFile::fake()->create('id.jpg', 100, 'image/jpeg')])
            ->assertCreated();
        $this->assertSame('owner', $deal->documents()->first()->uploaded_by);

        $this->postJson(route('portal.owner.files.store', str_repeat('a', 40)), ['category' => 'owner_id', 'file' => UploadedFile::fake()->create('id.jpg', 100, 'image/jpeg')])
            ->assertNotFound();
    }

    public function test_upload_later_keeps_the_deal_in_referred(): void
    {
        $deal = $this->makeDeal($this->signIn());

        $this->post(route('portal.deals.method', $deal), ['method' => 'later'])->assertRedirect(route('portal.deals.index'));
        $this->assertSame('later', $deal->fresh()->documents_method);
        $this->assertTrue($deal->fresh()->isWaitingOnAffiliate());
    }
}
