<?php

namespace Tests\Feature\MerchantApplication;

use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

class DocumentsPageTest extends ApplicationTestCase
{
    public function test_documents_page_shows_required_sections_and_saved_files(): void
    {
        $application = $this->signedApplication();
        $application->files()->create(['field' => 'statement_bank', 's3_key' => 'incoming/apply/x/a.pdf', 'original_name' => 'chase-sep.pdf', 'size' => 1468006]);

        $this->get(route('apply.show', $application))
            ->assertOk()
            ->assertSee('Required documents')
            ->assertSee('Bank statements')
            ->assertSee('chase-sep.pdf')
            ->assertSee('1.4 MB · Uploaded')
            ->assertSee('<span data-count="statement_bank">1</span> of 3 uploaded', false)
            ->assertSee('1/7')
            ->assertSee('id="submitDocs" disabled', false)
            ->assertSee('Finish later: email me a secure link')
            ->assertDontSee('incoming/apply/x/a.pdf');
    }

    public function test_new_location_page_asks_for_projections(): void
    {
        $application = $this->signedApplication(['new_location' => true]);

        $html = $this->get(route('apply.show', $application))->assertOk()->assertSee('0/2')->getContent();

        $this->assertMatchesRegularExpression('/data-show="statements"\s+hidden/', $html);
        $this->assertDoesNotMatchRegularExpression('/data-show="projections"\s+hidden/', $html);
    }

    public function test_submitted_application_shows_the_confirmation(): void
    {
        Storage::fake('s3');
        Queue::fake();
        $application = $this->signedApplication(['new_location' => true]);

        foreach (['driving_license' => 'id.pdf', 'projections' => 'plan.xlsx'] as $field => $name) {
            $key = "incoming/apply/{$application->public_id}/{$field}.pdf";
            Storage::disk('s3')->put($key, 'x');
            $this->postJson(route('apply.files.store', $application), ['field' => $field, 'key' => $key, 'name' => $name])->assertCreated();
        }

        $this->postJson(route('apply.submit', $application))->assertOk()->assertJson(['redirect' => route('apply.show', $application)]);

        $this->get(route('apply.show', $application))
            ->assertOk()
            ->assertSee('Application submitted.')
            ->assertSee('2 documents')
            ->assertDontSee('submitDocs');
    }
}
