<?php

namespace App\Http\Controllers\AffiliatePortal;

use App\Services\AffiliatePortal\DealService;
use App\Services\AffiliatePortal\PlacesService;
use Illuminate\Http\Request;

class PlacesController extends PortalController
{
    /**
     * Up to 5 restaurant/bar matches, each with the three automatic checks.
     */
    public function search(Request $request, PlacesService $places, DealService $deals)
    {
        $q = (string) $request->validate(['q' => 'required|string|max:200'])['q'];
        $results = $places->search($q);

        if ($results === null) {
            return response()->json(['message' => 'Search is unavailable right now. Enter the business yourself.'], 503);
        }

        $minRating = (float) config('affiliate-portal.min_rating');

        return response()->json(['results' => array_map(fn($p) => [
            'place_id' => $p['place_id'],
            'name' => $p['name'],
            'address' => $p['address'],
            'rating' => $p['rating'],
            'type_label' => $p['type_label'],
            'checks' => [
                'not_submitted' => !$deals->alreadySubmitted($p['place_id']),
                'funded_type' => $p['is_funded_type'],
                'rating_ok' => $p['rating'] !== null && $p['rating'] >= $minRating,
            ],
        ], $results)]);
    }
}
