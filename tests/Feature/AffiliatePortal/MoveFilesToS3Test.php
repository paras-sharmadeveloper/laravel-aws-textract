<?php

namespace Tests\Feature\AffiliatePortal;

use App\Models\AffiliatePortal\DealDocument;
use App\Models\AffiliatePortal\PortalResource;
use App\Models\AffiliatePortal\SupportTicket;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/** Portal files on S3 (submit-portal-bucket), and the command that moves the old local ones. */
class MoveFilesToS3Test extends PortalTestCase
{
    public function test_the_portal_disk_is_the_submit_portal_bucket(): void
    {
        $this->assertSame('s3', config('filesystems.disks.portal.driver'));
        $this->assertSame('submit-portal-bucket', config('filesystems.disks.portal.bucket'));
    }

    public function test_a_new_resource_goes_to_s3_when_the_portal_disk_is_set(): void
    {
        config(['affiliate-portal.disk' => 'portal']);
        Storage::fake('portal');
        $admin = User::create(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'Test-Pass-123', 'role_id' => Role::admin()->id]);

        $this->actingAs($admin)->post(route('admin.resources.store'), [
            'section' => 'introduce', 'type' => 'file', 'title' => 'One-pager',
            'file' => UploadedFile::fake()->create('one-pager.pdf', 30, 'application/pdf'), 'is_published' => '1',
        ])->assertRedirect(route('admin.resources.index'));

        $resource = PortalResource::sole();
        $this->assertSame('portal', $resource->file_disk);
        Storage::disk('portal')->assertExists($resource->file_path);

        // Affiliates download it from S3
        $this->signIn();
        $this->get(route('portal.resources.file', $resource))->assertOk()->assertDownload('one-pager.pdf');
    }

    public function test_the_command_moves_local_files_to_s3_and_skips_them_the_next_time(): void
    {
        Storage::fake('local');
        Storage::fake('portal');
        $account = $this->makeAccount();
        $deal = $this->makeDeal($account);

        Storage::disk('local')->put('affiliate-portal/resources/a.pdf', 'resource');
        Storage::disk('local')->put('affiliate-portal/deals/1/b.pdf', 'statement');
        Storage::disk('local')->put('affiliate-portal/support/c.png', 'screenshot');
        $resource = PortalResource::create(['section' => 'introduce', 'type' => 'file', 'title' => 'A', 'file_disk' => 'local', 'file_path' => 'affiliate-portal/resources/a.pdf', 'file_name' => 'a.pdf', 'file_size' => 8]);
        $document = DealDocument::create(['portal_deal_id' => $deal->id, 'category' => 'bank', 'original_name' => 'b.pdf', 'disk' => 'local', 'path' => 'affiliate-portal/deals/1/b.pdf', 'size' => 9]);
        $ticket = SupportTicket::create(['affiliate_id' => $account->affiliate_id, 'category' => 'other', 'message' => 'Hi', 'attachment_disk' => 'local', 'attachment_path' => 'affiliate-portal/support/c.png', 'attachment_name' => 'c.png']);
        // A record whose file is gone is reported and left alone
        $lost = PortalResource::create(['section' => 'introduce', 'type' => 'file', 'title' => 'Lost', 'file_disk' => 'local', 'file_path' => 'affiliate-portal/resources/gone.pdf', 'file_name' => 'gone.pdf', 'file_size' => 1]);

        // Dry run: nothing changes
        $this->artisan('affiliate-portal:move-files', ['--to' => 'portal', '--dry-run' => true])->assertSuccessful();
        $this->assertSame('local', $resource->fresh()->file_disk);
        Storage::disk('portal')->assertMissing('affiliate-portal/resources/a.pdf');

        $this->artisan('affiliate-portal:move-files', ['--to' => 'portal'])
            ->expectsOutputToContain('Moved: 3, missing: 1, failed: 0')
            ->assertSuccessful();

        $this->assertSame('portal', $resource->fresh()->file_disk);
        $this->assertSame('portal', $document->fresh()->disk);
        $this->assertSame('portal', $ticket->fresh()->attachment_disk);
        $this->assertSame('local', $lost->fresh()->file_disk);
        $this->assertSame('statement', Storage::disk('portal')->get('affiliate-portal/deals/1/b.pdf'));
        // The old copy stays unless --delete-old
        Storage::disk('local')->assertExists('affiliate-portal/resources/a.pdf');

        $this->artisan('affiliate-portal:move-files', ['--to' => 'portal'])->expectsOutputToContain('Moved: 0, missing: 1, failed: 0');
    }

    public function test_delete_old_removes_the_local_copy_and_a_local_target_is_refused(): void
    {
        Storage::fake('local');
        Storage::fake('portal');
        Storage::disk('local')->put('affiliate-portal/resources/a.pdf', 'resource');
        PortalResource::create(['section' => 'introduce', 'type' => 'file', 'title' => 'A', 'file_disk' => 'local', 'file_path' => 'affiliate-portal/resources/a.pdf', 'file_name' => 'a.pdf', 'file_size' => 8]);

        // AFFILIATE_PORTAL_DISK still local: nothing to move to
        config(['affiliate-portal.disk' => 'local']);
        $this->artisan('affiliate-portal:move-files')->assertFailed();

        config(['affiliate-portal.disk' => 'portal']);
        $this->artisan('affiliate-portal:move-files', ['--delete-old' => true])->assertSuccessful();

        Storage::disk('local')->assertMissing('affiliate-portal/resources/a.pdf');
        Storage::disk('portal')->assertExists('affiliate-portal/resources/a.pdf');
    }
}
