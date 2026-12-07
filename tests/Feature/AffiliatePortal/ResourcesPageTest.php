<?php

namespace Tests\Feature\AffiliatePortal;

use App\Models\AffiliatePortal\PortalResource;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class ResourcesPageTest extends PortalTestCase
{
    private function admin(): User
    {
        return User::create(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'Test-Pass-123', 'role_id' => Role::admin()->id]);
    }

    public function test_admin_adds_edits_and_deletes_a_file_link_and_text_resource(): void
    {
        Storage::fake('local');
        $admin = $this->actingAs($this->admin());

        $admin->post(route('admin.resources.store'), [
            'section' => 'introduce', 'type' => 'file', 'title' => 'Merchant one-pager', 'description' => 'For owners',
            'file' => UploadedFile::fake()->create('one-pager.pdf', 300, 'application/pdf'), 'is_published' => '1',
        ])->assertRedirect(route('admin.resources.index'));
        $admin->post(route('admin.resources.store'), ['section' => 'deals', 'type' => 'link', 'title' => 'Who qualifies', 'url' => 'https://docs.example.com/who', 'is_published' => '1']);
        $admin->post(route('admin.resources.store'), ['section' => 'program', 'type' => 'text', 'title' => 'Commission terms', 'body' => "Paid monthly.\n\nOn funded deals.", 'is_published' => '1']);

        $file = PortalResource::where('type', 'file')->firstOrFail();
        Storage::disk('local')->assertExists($file->file_path);
        $this->assertSame('one-pager.pdf', $file->file_name);

        $admin->get(route('admin.resources.index'))->assertOk()->assertSeeInOrder(['Merchant one-pager', 'Who qualifies', 'Commission terms']);

        // Replacing the file removes the old one; switching to a link drops it
        $old = $file->file_path;
        $admin->put(route('admin.resources.update', $file), ['section' => 'introduce', 'type' => 'file', 'title' => 'One-pager v2', 'file' => UploadedFile::fake()->create('v2.pdf', 10, 'application/pdf'), 'is_published' => '1'])
            ->assertRedirect(route('admin.resources.index'));
        Storage::disk('local')->assertMissing($old);
        $file->refresh();
        $this->assertSame('One-pager v2', $file->title);

        $admin->delete(route('admin.resources.destroy', $file))->assertRedirect(route('admin.resources.index'));
        Storage::disk('local')->assertMissing($file->file_path);
        $this->assertSame(2, PortalResource::count());
    }

    public function test_file_type_size_and_required_fields_are_checked(): void
    {
        Storage::fake('local');
        $admin = $this->actingAs($this->admin());

        $admin->post(route('admin.resources.store'), ['section' => 'introduce', 'type' => 'file', 'title' => 'Bad', 'file' => UploadedFile::fake()->create('run.exe', 10)])
            ->assertSessionHasErrors('file');
        $admin->post(route('admin.resources.store'), ['section' => 'introduce', 'type' => 'file', 'title' => 'Huge', 'file' => UploadedFile::fake()->create('big.pdf', PortalResource::MAX_KB + 1, 'application/pdf')])
            ->assertSessionHasErrors('file');
        $admin->post(route('admin.resources.store'), ['section' => 'introduce', 'type' => 'file', 'title' => 'No file'])->assertSessionHasErrors('file');
        $admin->post(route('admin.resources.store'), ['section' => 'introduce', 'type' => 'link', 'title' => 'Bad link', 'url' => 'javascript:alert(1)'])->assertSessionHasErrors('url');
        $admin->post(route('admin.resources.store'), ['section' => 'nope', 'type' => 'text', 'title' => 'x'])->assertSessionHasErrors(['section', 'body']);
        $this->assertSame(0, PortalResource::count());
    }

    public function test_affiliates_see_only_published_resources_and_can_open_them(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('affiliate-portal/resources/a.pdf', 'pdf-bytes');
        $file = PortalResource::create(['section' => 'introduce', 'type' => 'file', 'title' => 'Merchant one-pager', 'file_disk' => 'local', 'file_path' => 'affiliate-portal/resources/a.pdf', 'file_name' => 'one-pager.pdf', 'file_size' => 2048]);
        $link = PortalResource::create(['section' => 'deals', 'type' => 'link', 'title' => 'Who qualifies', 'url' => 'https://docs.example.com/who']);
        $text = PortalResource::create(['section' => 'program', 'type' => 'text', 'title' => 'Commission terms', 'body' => "Paid monthly.\n\n<b>On funded deals.</b>"]);
        $hidden = PortalResource::create(['section' => 'program', 'type' => 'text', 'title' => 'Draft terms', 'body' => 'x', 'is_published' => false]);
        config(['services.landing.video_url' => null]);
        $account = $this->signIn();

        $this->get(route('portal.resources'))
            ->assertOk()
            ->assertSeeInOrder(['INTRODUCE DPS', 'Merchant one-pager', 'PDF · 2 KB', 'Your landing page', 'SUBMIT BETTER DEALS', 'Who qualifies', 'PROGRAM', 'Commission terms'])
            ->assertSee('href="https://docs.example.com/who"', false)
            ->assertSee('data-copy="' . $account->affiliate->landingLink() . '"', false)
            ->assertSee('Coming soon')
            ->assertDontSee('Draft terms');

        $this->get(route('portal.resources.file', $file))->assertOk()->assertDownload('one-pager.pdf');
        $this->get(route('portal.resources.show', $text))->assertOk()->assertSee('Paid monthly.')->assertSee('&lt;b&gt;On funded deals.&lt;/b&gt;', false);
        $this->get(route('portal.resources.show', $hidden))->assertNotFound();
        $this->get(route('portal.resources.show', $link))->assertNotFound();
    }

    public function test_only_admins_with_affiliate_access_manage_resources(): void
    {
        $this->get(route('admin.resources.index'))->assertRedirect();
        $this->signIn();
        $this->get(route('portal.resources.file', 999))->assertNotFound();
    }
}
