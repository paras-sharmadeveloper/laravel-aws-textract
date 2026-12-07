<?php

namespace Tests\Feature\AffiliatePortal;

use App\Services\AffiliatePortal\DealService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class OwnerUploadPageTest extends PortalTestCase
{
    private function link(): array
    {
        $deal = $this->makeDeal($this->makeAccount('jane'));
        $token = app(DealService::class)->issueOwnerLink($deal);

        return [$deal->fresh(), $token];
    }

    public function test_owner_link_opens_the_upload_page_without_a_login(): void
    {
        [$deal, $token] = $this->link();

        $this->get(route('portal.owner.show', $token))
            ->assertOk()
            ->assertSee('Upload your documents')
            ->assertSee('Hi Sam')
            ->assertSeeInOrder(['Owner ID', 'Bank statements', 'Processing statements', 'Recommended'])
            ->assertSee('from your current processor')
            ->assertSee(route('portal.owner.files.store', $token))
            ->assertSee('id="submitDocs" disabled', false)
            ->assertDontSee('new location with no statement history')
            ->assertDontSee('portal-side', false);

        $this->assertNotNull($deal->fresh()->owner_link_opened_at);
    }

    public function test_owner_uploads_everything_and_submits(): void
    {
        Storage::fake('local');
        [$deal, $token] = $this->link();

        foreach (['owner_id' => 1, 'bank' => 3, 'processing' => 3] as $category => $n) {
            foreach (range(1, $n) as $i) {
                $this->postJson(route('portal.owner.files.store', $token), ['category' => $category, 'file' => UploadedFile::fake()->create("{$category}{$i}.pdf", 50, 'application/pdf')])->assertCreated();
            }
        }

        $this->get(route('portal.owner.show', $token))->assertSee('7/7')->assertSee('bank2.pdf')->assertDontSee('id="submitDocs" disabled', false);

        $this->post(route('portal.owner.submit', $token))->assertRedirect(route('portal.owner.show', $token));
        $this->assertSame('docs_in', $deal->fresh()->stage);

        $this->get(route('portal.owner.show', $token))
            ->assertOk()
            ->assertSee('Your documents are in')
            ->assertSee('Thank you. Your documents are in and DPS is reviewing them.')
            ->assertSee('processing3.pdf')
            ->assertDontSee('id="submitDocs"', false);
    }

    public function test_bad_or_replaced_link_is_not_found(): void
    {
        [$deal, $token] = $this->link();
        $this->get(route('portal.owner.show', str_repeat('a', 40)))->assertNotFound();

        app(DealService::class)->issueOwnerLink($deal);
        $this->get(route('portal.owner.show', $token))->assertNotFound();
    }

    public function test_affiliate_upload_page_still_has_remove_and_new_location(): void
    {
        Storage::fake('local');
        $deal = $this->makeDeal($this->signIn());
        $this->postJson(route('portal.deals.files.store', $deal), ['category' => 'owner_id', 'file' => UploadedFile::fake()->create('id.pdf', 50, 'application/pdf')])->assertCreated();

        $this->get(route('portal.deals.upload', $deal))
            ->assertSee('data-removable', false)
            ->assertSee('Remove id.pdf')
            ->assertSee('new location with no statement history')
            ->assertSee('from their current processor')
            ->assertSee('Email the owner a link for the rest');
    }

    public function test_owner_removes_a_file_they_uploaded(): void
    {
        Storage::fake('local');
        [$deal, $token] = $this->link();

        $id = $this->postJson(route('portal.owner.files.store', $token), ['category' => 'bank', 'file' => UploadedFile::fake()->create('wrong.pdf', 50, 'application/pdf')])
            ->assertCreated()->json('document.id');
        $path = $deal->documents()->find($id)->path;

        $this->get(route('portal.owner.show', $token))->assertSee('Remove wrong.pdf')->assertSee(route('portal.owner.files.destroy', [$token, $id]));

        $this->deleteJson(route('portal.owner.files.destroy', [$token, $id]))->assertOk()->assertJsonPath('progress.uploaded', 0);
        $this->assertSame(0, $deal->documents()->count());
        Storage::disk('local')->assertMissing($path);
    }

    public function test_owner_cannot_remove_the_affiliates_files_or_another_deals(): void
    {
        Storage::fake('local');
        $deal = $this->makeDeal($this->signIn());
        $token = app(DealService::class)->issueOwnerLink($deal);
        $mine = $this->postJson(route('portal.deals.files.store', $deal), ['category' => 'owner_id', 'file' => UploadedFile::fake()->create('affiliate-id.pdf', 50, 'application/pdf')])->json('document.id');

        $other = $this->makeDeal($this->makeAccount('other'));
        $otherToken = app(DealService::class)->issueOwnerLink($other);
        $theirs = $this->postJson(route('portal.owner.files.store', $otherToken), ['category' => 'bank', 'file' => UploadedFile::fake()->create('b.pdf', 50, 'application/pdf')])->json('document.id');

        $this->get(route('portal.owner.show', $token))->assertSee('affiliate-id.pdf')->assertDontSee('Remove affiliate-id.pdf')
            ->assertSee("Files Jane Doe added for you can't be removed here", false);
        $this->deleteJson(route('portal.owner.files.destroy', [$token, $mine]))->assertNotFound();
        $this->deleteJson(route('portal.owner.files.destroy', [$token, $theirs]))->assertNotFound();
        $this->assertSame(2, \App\Models\AffiliatePortal\DealDocument::count());
    }

    public function test_owner_cannot_remove_files_after_submitting(): void
    {
        Storage::fake('local');
        [$deal, $token] = $this->link();
        $ids = [];
        foreach (['owner_id' => 1, 'bank' => 3, 'processing' => 3] as $category => $n) {
            foreach (range(1, $n) as $i) {
                $ids[] = $this->postJson(route('portal.owner.files.store', $token), ['category' => $category, 'file' => UploadedFile::fake()->create("{$category}{$i}.pdf", 50, 'application/pdf')])->json('document.id');
            }
        }
        $this->post(route('portal.owner.submit', $token));

        $this->deleteJson(route('portal.owner.files.destroy', [$token, $ids[0]]))->assertStatus(409);
        $this->assertSame(7, $deal->documents()->count());
    }
}
