<?php

namespace App\Http\Controllers\MerchantApplication;

use App\Http\Controllers\Controller;
use App\Services\MerchantApplication\BusinessSearchService;
use Illuminate\Http\Request;

class BusinessSearchController extends Controller
{
    /**
     * Step 1 business search. 200 with results (possibly empty), or 503 when Google
     * could not be searched, so the page can show its error state.
     */
    public function __invoke(Request $request, BusinessSearchService $places)
    {
        $query = (string) $request->validate(['q' => 'required|string|max:120'])['q'];
        $results = $places->search($query);

        if ($results === null) {
            return response()->json(['message' => "Search isn't working right now. Please try again in a minute."], 503);
        }

        return response()->json(['results' => array_map([BusinessSearchService::class, 'forBrowser'], $results)]);
    }
}
