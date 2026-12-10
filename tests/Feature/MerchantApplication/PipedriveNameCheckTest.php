<?php

namespace Tests\Feature\MerchantApplication;

use App\Services\MerchantApplication\PipedriveApplication;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/** Step 1 "already in our system": the business name is checked in Pipedrive too, not only the address. */
class PipedriveNameCheckTest extends ApplicationTestCase
{
    private const PD = 'https://acme.pipedrive.com/v1';

    protected function setUp(): void
    {
        parent::setUp();
        config(['affiliate-portal-pipedrive.enabled' => true, 'services.pipedrive.base_url' => self::PD,
            'services.pipedrive.api_key' => 'test-token', 'services.pipedrive.owner_id' => 7]);
    }

    private function place(): array
    {
        return ['name' => 'Bella Notte Trattoria', 'street' => '12 Court Street', 'street_short' => '12 Court St',
            'city' => 'Brooklyn', 'postal_code' => '11201'];
    }

    /** No organization at the address; $named come back from the name search, with a deal each. */
    private function fakePipedrive(array $named): void
    {
        Http::fake([
            self::PD . '/organizations/search*' => function (Request $r) use ($named) {
                parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $q);

                return Http::response(['data' => ['items' => ($q['fields'] ?? '') === 'name'
                    ? array_map(fn($org) => ['item' => $org], $named) : []]]);
            },
            self::PD . '/organizations/*/deals*' => Http::response(['data' => [['id' => 5]]]),
        ]);
    }

    public function test_the_same_business_name_in_the_same_zip_is_already_in_the_system(): void
    {
        $this->fakePipedrive([['id' => 1, 'name' => 'The Bella Notte Trattoria, LLC', 'address' => '99 Other St, Brooklyn, NY 11201, USA']]);

        $this->assertFalse(app(PipedriveApplication::class)->existingCheck($this->place())['ok']);
    }

    public function test_the_same_name_elsewhere_or_a_different_name_does_not_block(): void
    {
        $this->fakePipedrive([
            ['id' => 1, 'name' => 'Bella Notte Trattoria', 'address' => '5 Main St, Hoboken, NJ 07030, USA'],
            ['id' => 2, 'name' => 'Bella Notte Pizza', 'address' => '12 Court St, Brooklyn, NY 11201, USA'],
        ]);

        $this->assertTrue(app(PipedriveApplication::class)->existingCheck($this->place())['ok']);
        Http::assertNotSent(fn(Request $r) => str_contains($r->url(), '/deals'));
    }
}
