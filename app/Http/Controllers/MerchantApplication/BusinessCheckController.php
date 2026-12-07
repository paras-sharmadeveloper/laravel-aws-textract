<?php

namespace App\Http\Controllers\MerchantApplication;

use App\Http\Controllers\Controller;
use App\Services\MerchantApplication\BusinessSearchService;
use App\Services\MerchantApplication\PipedriveApplication;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Step 1, right after a business is picked: is this address already in Pipedrive?
 * The address comes from Google (by place id), never from the browser.
 * The same check runs again on the server when the form is sent.
 */
class BusinessCheckController extends Controller
{
    public function __invoke(Request $request, BusinessSearchService $places, PipedriveApplication $pipedrive)
    {
        $placeId = (string) $request->validate(['place_id' => 'required|string|max:300'])['place_id'];
        $place = $places->details($placeId);

        if (!$place) {
            return response()->json(['message' => "We couldn't look up this business. Please try again."], 503);
        }

        try {
            return response()->json($pipedrive->existingCheck($place));
        } catch (\Throwable $e) {
            Log::warning('Merchant application: Pipedrive address check failed', ['error' => $e->getMessage()]);

            return response()->json(['message' => "We couldn't finish our checks just now. Please try again in a minute."], 503);
        }
    }
}
