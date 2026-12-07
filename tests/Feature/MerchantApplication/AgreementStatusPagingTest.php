<?php

namespace Tests\Feature\MerchantApplication;

use App\Services\MerchantApplication\GhlService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/** GHL rejects a documents page over 21 ("limit must not be greater than 21"), so the lookup pages. */
class AgreementStatusPagingTest extends ApplicationTestCase
{
    public function test_status_reads_small_pages_until_it_finds_the_document(): void
    {
        $this->fakeApis();
        $other = fn($i) => ['_id' => "other-$i", 'status' => ['sent'], 'recipients' => []];

        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(function (Request $r) use ($other) {
            parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $q);
            if ((int) ($q['limit'] ?? 0) > 21) {
                return Http::response(['message' => ['limit must not be greater than 21']], 422);
            }

            return (int) ($q['skip'] ?? 0) === 0
                ? Http::response(['documents' => array_map($other, range(1, 20))])
                : Http::response(['documents' => [$this->ghlDocument(signed: true)]]);
        });

        $state = app(GhlService::class)->agreementStatus('doc-1', now()->subHour());

        $this->assertTrue($state['found']);
        $this->assertTrue($state['signed']);
        Http::assertSentCount(2);
    }

    public function test_a_short_page_without_the_document_ends_the_lookup(): void
    {
        $this->fakeApis(ghl: ['documents' => Http::response(['documents' => [['_id' => 'other', 'status' => ['sent']]]])]);

        $state = app(GhlService::class)->agreementStatus('doc-1', now()->subHour());

        $this->assertFalse($state['found']);
        Http::assertSent(fn(Request $r) => str_contains($r->url(), '/proposals/document') && str_contains($r->url(), 'limit=20'));
    }
}
