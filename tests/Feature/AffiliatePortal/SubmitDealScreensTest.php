<?php

namespace Tests\Feature\AffiliatePortal;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class SubmitDealScreensTest extends PortalTestCase
{
    public function test_submit_a_deal_page_starts_with_the_search(): void
    {
        config(['affiliate-portal.google_places_key' => 'test-key']);
        $this->signIn();

        $this->get(route('portal.deals.create'))
            ->assertOk()
            ->assertSee('Submit a Referral')
            ->assertSee('Step 1 of 2')
            ->assertSee('data-mode="search"', false)
            ->assertSee("Can't find it? Enter it yourself", false)
            ->assertSee('Full-service restaurant')
            ->assertSee('$50K+ a month in card sales')
            ->assertSee('Save &amp; continue to documents', false);
    }

    public function test_without_google_the_page_starts_in_enter_it_yourself_mode(): void
    {
        config(['affiliate-portal.google_places_key' => null]);
        $this->signIn();

        $this->get(route('portal.deals.create'))->assertOk()
            ->assertSee('data-mode="manual"', false)
            ->assertDontSee('Search for it instead');
    }

    public function test_errors_keep_what_was_typed(): void
    {
        $this->signIn();

        $this->from(route('portal.deals.create'))->post(route('portal.deals.store'), [
            'business_name' => 'Harbor Street Grill', 'address' => '1 Harbor St', 'business_type' => 'Bar / Lounge',
            'locations' => 2, 'owner_first_name' => 'Sam', 'owner_last_name' => 'Lee', 'owner_phone' => '123', 'owner_email' => 'sam@example.com',
        ])->assertRedirect(route('portal.deals.create'));

        $this->get(route('portal.deals.create'))
            ->assertSee('Enter a 10-digit US cell number.')
            ->assertSee('value="Harbor Street Grill"', false)
            ->assertSee('data-mode="manual"', false)
            ->assertSee('<option value="Bar / Lounge" selected>', false);
    }

    public function test_documents_step_offers_the_three_ways(): void
    {
        $deal = $this->makeDeal($this->signIn());

        $this->get(route('portal.deals.documents', $deal))
            ->assertOk()
            ->assertSee('Harbor Street Grill is saved and credited to you.')
            ->assertSee('Upload them now')->assertSee('Send the owner a secure link')->assertSee("I'll upload later")
            ->assertSee('value="sam@example.com"', false)
            ->assertSee('(646) 555-0199')
            ->assertSee(route('portal.deals.method', $deal))
            // "Upload them now" uploads right here (design: SubmitDocs)
            ->assertSeeInOrder(['How should we get the documents?', 'Required', 'Owner ID', 'Bank statements', 'Processing statements', 'Recommended', 'Submit documents'])
            ->assertSee(route('portal.deals.files.store', $deal))
            ->assertSee(route('portal.deals.submit', $deal))
            ->assertSee('Send link &amp; finish', false)->assertSee('Finish without documents')
            ->assertSee('Back to deal info')
            ->assertSee('js/affiliate-portal/deal-upload.js');
    }

    public function test_upload_now_page_lists_sections_and_existing_files(): void
    {
        Storage::fake('local');
        $deal = $this->makeDeal($this->signIn());
        $this->postJson(route('portal.deals.files.store', $deal), ['category' => 'bank', 'file' => UploadedFile::fake()->create('chase-sep.pdf', 50, 'application/pdf')])->assertCreated();

        $this->get(route('portal.deals.upload', $deal))
            ->assertOk()
            ->assertSee('Upload documents')
            ->assertSeeInOrder(['Owner ID', 'Bank statements', 'Processing statements', 'Recommended'])
            ->assertSee('chase-sep.pdf')
            ->assertSee('1/7')
            ->assertSee('id="submitDocs" disabled', false)
            ->assertSee('Unlocks at 7 of 7.');
    }

    public function test_new_location_upload_page_asks_for_projections(): void
    {
        $deal = $this->makeDeal($this->signIn());
        $deal->update(['new_location' => true]);

        $html = $this->get(route('portal.deals.upload', $deal))->assertOk()->assertSee('0/2')->getContent();

        $this->assertMatchesRegularExpression('/data-category="bank"\s+hidden/', $html);
        $this->assertDoesNotMatchRegularExpression('/data-category="projections"\s+hidden/', $html);
    }

    public function test_board_buttons_now_link_to_the_new_screens(): void
    {
        $deal = $this->makeDeal($this->signIn());

        $this->get(route('portal.deals.index', ['deal' => $deal->id]))
            ->assertSee(route('portal.deals.create'))
            ->assertSee('Submit a Referral')
            ->assertSee(route('portal.deals.upload', $deal))
            ->assertSee('Upload missing docs');
    }

    public function test_another_affiliates_deal_screens_are_not_found(): void
    {
        $deal = $this->makeDeal($this->makeAccount('other'));
        $this->signIn();

        $this->get(route('portal.deals.documents', $deal))->assertNotFound();
        $this->get(route('portal.deals.upload', $deal))->assertNotFound();
    }

    public function test_sidebar_marks_submit_a_deal_as_current_on_its_steps(): void
    {
        $deal = $this->makeDeal($this->signIn());

        foreach ([route('portal.deals.create'), route('portal.deals.documents', $deal)] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertMatchesRegularExpression('/class="portal-cta"\s+aria-current="page"/', $html);
            $this->assertDoesNotMatchRegularExpression('/aria-current="page"><svg[^>]*>.*?<\/svg><span>My deals/s', $html);
        }

        $html = $this->get(route('portal.deals.index'))->getContent();
        $this->assertDoesNotMatchRegularExpression('/class="portal-cta"\s+aria-current/', $html);
        $this->assertMatchesRegularExpression('/aria-current="page"><svg[^>]*>.*?<\/svg><span>My deals/s', $html);
    }
}
