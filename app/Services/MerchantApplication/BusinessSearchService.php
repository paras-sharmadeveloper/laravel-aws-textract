<?php

namespace App\Services\MerchantApplication;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Business search for the merchant application with Google Places API (New).
 * US businesses only, and only the hospitality types in config('merchant-application.place_types').
 * All calls are made from the server; the key never reaches the browser.
 */
class BusinessSearchService
{
    private const SEARCH_URL = 'https://places.googleapis.com/v1/places:searchText';

    private const DETAILS_URL = 'https://places.googleapis.com/v1/places/';

    private const FIELDS = ['id', 'displayName', 'formattedAddress', 'addressComponents', 'location', 'rating', 'types', 'primaryTypeDisplayName'];

    public function configured(): bool
    {
        return filled(config('merchant-application.google_places_key'));
    }

    /**
     * Up to 5 matches. [] means no results; null means the search itself failed.
     */
    public function search(string $query): ?array
    {
        $query = trim($query);

        if (mb_strlen($query) < 2) {
            return [];
        }

        if (!$this->configured()) {
            return null;
        }

        return Cache::remember('apply-places:' . md5(mb_strtolower($query)), now()->addMinutes(10), function () use ($query) {
            $response = $this->request(fn() => Http::timeout(8)
                ->withHeaders($this->headers(array_map(fn($f) => "places.{$f}", self::FIELDS)))
                ->post(self::SEARCH_URL, ['textQuery' => $query, 'pageSize' => 20, 'regionCode' => 'US']));

            if ($response === null) {
                return null;
            }

            return collect($response['places'] ?? [])
                ->map(fn($p) => $this->format($p))
                ->filter(fn($p) => $this->accepted($p))
                ->take(5)
                ->values()
                ->all();
        });
    }

    /**
     * Fresh details for one place, so the rating, name and address saved on an application
     * come from Google and not from the browser. Null when it cannot be read.
     */
    public function details(string $placeId): ?array
    {
        if (!$this->configured() || !preg_match('/^[A-Za-z0-9_-]{10,300}$/', $placeId)) {
            return null;
        }

        return Cache::remember('apply-place:' . $placeId, now()->addHours(2), function () use ($placeId) {
            $response = $this->request(fn() => Http::timeout(8)
                ->withHeaders($this->headers(self::FIELDS))
                ->get(self::DETAILS_URL . $placeId));

            return $response ? $this->format($response) : null;
        }) ?: null;
    }

    /** "8200 N Sarival Ave, Waddell, AZ 85355, USA" → "Waddell": the part before "STATE ZIP". */
    public static function cityFromAddress(string $address): ?string
    {
        $parts = array_map('trim', explode(',', $address));

        foreach ($parts as $i => $part) {
            if ($i > 0 && preg_match('/^[A-Z]{2}(\s+\d{5}(-\d{4})?)?$/', $part)) {
                return $parts[$i - 1] !== '' && !preg_match('/^\d/', $parts[$i - 1]) ? $parts[$i - 1] : null;
            }
        }

        return null;
    }

    /** A US place of an allowed type. */
    public function accepted(array $place): bool
    {
        return $place['place_id'] && $place['country'] === 'US' && $place['is_hospitality'];
    }

    public function format(array $place): array
    {
        $types = $place['types'] ?? [];
        $part = fn(string $type, string $key = 'shortText') => collect($place['addressComponents'] ?? [])
            ->first(fn($c) => in_array($type, $c['types'] ?? []))[$key] ?? null;

        $street = trim(($part('street_number') ?? '') . ' ' . ($part('route', 'longText') ?? ''));

        return [
            'place_id' => $place['id'] ?? null,
            'name' => $place['displayName']['text'] ?? '',
            'address' => $place['formattedAddress'] ?? '',
            'street' => $street ?: null,
            // Short form too ("2799 NY-112" next to "2799 New York 112"), for matching Pipedrive addresses
            'street_short' => trim(($part('street_number') ?? '') . ' ' . ($part('route') ?? '')) ?: null,
            // Some places have no locality (e.g. "Waddell, AZ" is only a neighborhood): then the
            // other parts, and last the city as written in the address
            'city' => $part('locality', 'longText') ?? $part('sublocality', 'longText') ?? $part('postal_town', 'longText')
                ?? $part('administrative_area_level_3', 'longText') ?? $part('neighborhood', 'longText')
                ?? self::cityFromAddress($place['formattedAddress'] ?? ''),
            'state' => $part('administrative_area_level_1'),
            'postal_code' => $part('postal_code', 'longText'),
            'country' => $part('country'),
            'latitude' => $place['location']['latitude'] ?? null,
            'longitude' => $place['location']['longitude'] ?? null,
            'rating' => isset($place['rating']) ? round((float) $place['rating'], 1) : null,
            'type_label' => $place['primaryTypeDisplayName']['text'] ?? null,
            'types' => $types,
            'is_hospitality' => (bool) array_intersect($types, config('merchant-application.place_types')),
        ];
    }

    /** What the browser is allowed to see of a place. */
    public static function forBrowser(array $place): array
    {
        return array_intersect_key($place, array_flip(['place_id', 'name', 'address', 'rating', 'type_label']));
    }

    private function headers(array $fields): array
    {
        return [
            'X-Goog-Api-Key' => config('merchant-application.google_places_key'),
            'X-Goog-FieldMask' => implode(',', $fields),
        ];
    }

    private function request(callable $send): ?array
    {
        try {
            $response = $send();
        } catch (\Throwable $e) {
            Log::warning('Merchant application places request failed', ['error' => $e->getMessage()]);

            return null;
        }

        if (!$response->successful()) {
            Log::warning('Merchant application places request failed', ['status' => $response->status(), 'body' => $response->body()]);

            return null;
        }

        return $response->json() ?? [];
    }
}
