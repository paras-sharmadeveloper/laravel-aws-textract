<?php

namespace Tests\Feature\MerchantApplication;

use App\Models\MerchantApplication\Application;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

abstract class ApplicationTestCase extends TestCase
{
    use RefreshDatabase;

    protected const PLACE_ID = 'ChIJ_bella_notte_trattoria_1';

    protected const GHL = 'https://services.leadconnectorhq.com';

    protected function setUp(): void
    {
        parent::setUp();
        // Emails stay in memory, never a real SMTP server
        config(['mail.default' => 'array']);

        config([
            'merchant-application.google_places_key' => 'test-places-key',
            'merchant-application.ghl.api_key' => 'test-ghl-key',
            'merchant-application.ghl.location_id' => 'loc-1',
            'merchant-application.ghl.agreement_template_id' => 'tpl-1',
            'merchant-application.ghl.user_id' => 'user-1',
            'merchant-application.ghl.webhook_secret' => 'hook-secret',
        ]);
    }

    /** A Google Places (New) place as the API returns it. */
    protected function googlePlace(array $overrides = []): array
    {
        return array_replace([
            'id' => self::PLACE_ID,
            'displayName' => ['text' => 'Bella Notte Trattoria'],
            'formattedAddress' => '12 Court St, Brooklyn, NY 11201, USA',
            'addressComponents' => [
                ['longText' => '12', 'shortText' => '12', 'types' => ['street_number']],
                ['longText' => 'Court Street', 'shortText' => 'Court St', 'types' => ['route']],
                ['longText' => 'Brooklyn', 'shortText' => 'Brooklyn', 'types' => ['locality']],
                ['longText' => 'New York', 'shortText' => 'NY', 'types' => ['administrative_area_level_1']],
                ['longText' => '11201', 'shortText' => '11201', 'types' => ['postal_code']],
                ['longText' => 'United States', 'shortText' => 'US', 'types' => ['country']],
            ],
            'location' => ['latitude' => 40.6925, 'longitude' => -73.9918],
            'rating' => 4.6,
            'types' => ['italian_restaurant', 'restaurant', 'food'],
            'primaryTypeDisplayName' => ['text' => 'Italian restaurant'],
        ], $overrides);
    }

    /**
     * Fake Google and GHL. $ghl overrides individual GHL answers:
     * duplicate (contact or null), opportunities (array), upsert, send, documents.
     */
    protected function fakeApis(array $place = [], array $ghl = []): void
    {
        $ghl += [
            'duplicate' => null,
            'opportunities' => [],
            'upsert' => Http::response(['new' => true, 'contact' => ['id' => 'contact-new']]),
            'send' => Http::response(['success' => true, 'links' => [['documentId' => 'doc-1', 'referenceId' => 'r1']]]),
            'documents' => Http::response(['documents' => [$this->ghlDocument()]]),
        ];

        // Start from a clean fake: earlier stubs would otherwise win over these
        Http::swap(new Factory);

        Http::fake([
            'places.googleapis.com/v1/places/*' => Http::response($this->googlePlace($place)),
            self::GHL . '/contacts/search/duplicate*' => Http::response(['contact' => $ghl['duplicate']]),
            self::GHL . '/opportunities/search*' => Http::response(['opportunities' => $ghl['opportunities']]),
            self::GHL . '/contacts/upsert' => $ghl['upsert'],
            self::GHL . '/proposals/templates/send' => $ghl['send'],
            self::GHL . '/proposals/document*' => $ghl['documents'],
        ]);
    }

    protected function ghlDocument(bool $signed = false): array
    {
        return [
            '_id' => 'doc-1',
            'status' => [$signed ? 'completed' : 'sent'],
            'recipients' => [[
                'id' => 'contact-new', 'email' => 'sam@example.com', 'role' => 'signer',
                'hasCompleted' => $signed, 'isPrimary' => true, 'signingOrder' => 1,
                'shareLink' => 'https://link.example.com/documents/doc-1',
            ]],
        ];
    }

    protected function step1(array $overrides = []): array
    {
        return array_replace([
            'place_id' => self::PLACE_ID,
            'establishment_type' => 'Casual / Sit-down',
            'locations' => 1,
            'owner_first_name' => 'Sam',
            'owner_last_name' => 'Lee',
            'owner_email' => 'Sam@Example.com',
            'owner_phone' => '+1 (646) 555-0199',
        ], $overrides);
    }

    /** A signed application that this test's session can open. */
    protected function signedApplication(array $attributes = []): Application
    {
        $application = Application::create($attributes + [
            'status' => 'signed',
            'place_id' => self::PLACE_ID,
            'business_name' => 'Bella Notte Trattoria',
            'address' => '12 Court St, Brooklyn, NY 11201, USA',
            'google_rating' => 4.6,
            'establishment_type' => 'Casual / Sit-down',
            'locations' => 1,
            'owner_first_name' => 'Sam',
            'owner_last_name' => 'Lee',
            'owner_email' => 'sam@example.com',
            'owner_phone' => '6465550199',
            'ghl_contact_id' => 'contact-new',
            'ghl_document_id' => 'doc-1',
            'agreement_sent_at' => now(),
            'signed_at' => now(),
        ]);

        $this->withSession(['merchant_applications' => [$application->public_id]]);

        return $application;
    }
}
