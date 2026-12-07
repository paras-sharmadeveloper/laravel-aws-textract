<?php

namespace Tests\Feature\AffiliatePortal;

use Illuminate\Support\Facades\Http;

class PlacesSearchTest extends PortalTestCase
{
    public function test_search_returns_only_restaurants_and_bars_with_checks(): void
    {
        config(['affiliate-portal.google_places_key' => 'test-key']);
        Http::fake(['places.googleapis.com/*' => Http::response(['places' => [
            ['id' => 'p1', 'displayName' => ['text' => 'Bella Notte Pizzeria'], 'formattedAddress' => 'Queens, NY', 'rating' => 3.8, 'types' => ['pizza_restaurant', 'restaurant'], 'primaryTypeDisplayName' => ['text' => 'Pizza restaurant']],
            ['id' => 'p2', 'displayName' => ['text' => 'Bella Notte Nails'], 'formattedAddress' => 'Queens, NY', 'rating' => 4.9, 'types' => ['beauty_salon']],
            ['id' => 'p3', 'displayName' => ['text' => 'Bella Notte Lounge'], 'formattedAddress' => 'Hoboken, NJ', 'rating' => 4.4, 'types' => ['bar']],
        ]])]);
        $account = $this->signIn();
        $this->makeDeal($account, ['place_id' => 'p3']);

        $response = $this->getJson(route('portal.places.search', ['q' => 'bella notte']))->assertOk();

        $this->assertSame(['p1', 'p3'], array_column($response->json('results'), 'place_id'));
        $response->assertJsonPath('results.0.checks.rating_ok', false)
            ->assertJsonPath('results.0.checks.not_submitted', true)
            ->assertJsonPath('results.1.checks.rating_ok', true)
            ->assertJsonPath('results.1.checks.not_submitted', false);

        Http::assertSent(fn($r) => $r->hasHeader('X-Goog-Api-Key', 'test-key'));
    }

    public function test_search_failure_returns_503_for_manual_entry(): void
    {
        config(['affiliate-portal.google_places_key' => 'test-key']);
        Http::fake(['places.googleapis.com/*' => Http::response('denied', 403)]);
        $this->signIn();

        $this->getJson(route('portal.places.search', ['q' => 'anything']))->assertStatus(503);
    }
}
