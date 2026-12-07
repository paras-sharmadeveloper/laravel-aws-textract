<?php

namespace App\Services\AffiliatePortal;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Business search with Google Places API (New), limited to restaurants, bars and cafés.
 */
class PlacesService
{
    private const ENDPOINT = 'https://places.googleapis.com/v1/places:searchText';

    private const FIELDS = 'places.id,places.displayName,places.formattedAddress,places.rating,places.types,places.primaryTypeDisplayName';

    /** Google place types that count as "restaurant or bar" */
    public const FUNDED_TYPES = [
        'restaurant', 'bar', 'cafe', 'night_club', 'meal_takeaway', 'meal_delivery', 'bakery', 'coffee_shop',
        'pub', 'wine_bar', 'pizza_restaurant', 'fast_food_restaurant', 'sandwich_shop', 'diner', 'bar_and_grill',
    ];

    public function configured(): bool
    {
        return filled(config('affiliate-portal.google_places_key'));
    }

    /**
     * Up to 5 matches for a name or address. Returns null when the search itself failed,
     * so the page can fall back to manual entry.
     */
    public function search(string $query): ?array
    {
        $query = trim($query);

        if (mb_strlen($query) < 2 || !$this->configured()) {
            return mb_strlen($query) < 2 ? [] : null;
        }

        return Cache::remember('portal-places:' . md5(mb_strtolower($query)), now()->addMinutes(10), function () use ($query) {
            try {
                $response = Http::timeout(8)
                    ->withHeaders([
                        'X-Goog-Api-Key' => config('affiliate-portal.google_places_key'),
                        'X-Goog-FieldMask' => self::FIELDS,
                    ])
                    ->post(self::ENDPOINT, ['textQuery' => $query, 'pageSize' => 10, 'regionCode' => 'US']);
            } catch (\Throwable $e) {
                Log::warning('Portal places search failed', ['error' => $e->getMessage()]);

                return null;
            }

            if (!$response->successful()) {
                Log::warning('Portal places search failed', ['status' => $response->status(), 'body' => $response->body()]);

                return null;
            }

            return collect($response->json('places', []))
                ->map(fn($p) => $this->format($p))
                ->filter(fn($p) => $p['is_funded_type'] && $p['place_id'])
                ->take(5)
                ->each(fn($p) => Cache::put('portal-place:' . $p['place_id'], $p, now()->addHours(2)))
                ->values()
                ->all();
        });
    }

    /**
     * A place picked from a recent search. The server keeps its own copy, so the rating and
     * type saved on a deal never come from the browser.
     */
    public function remembered(?string $placeId): ?array
    {
        return $placeId ? Cache::get('portal-place:' . $placeId) : null;
    }

    public function format(array $place): array
    {
        $types = $place['types'] ?? [];

        return [
            'place_id' => $place['id'] ?? null,
            'name' => $place['displayName']['text'] ?? '',
            'address' => $place['formattedAddress'] ?? '',
            'rating' => isset($place['rating']) ? round((float) $place['rating'], 1) : null,
            'type_label' => $place['primaryTypeDisplayName']['text'] ?? null,
            'types' => $types,
            'is_funded_type' => (bool) array_intersect($types, self::FUNDED_TYPES),
        ];
    }
}
