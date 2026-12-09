<?php

namespace App\Http\Controllers\AffiliatePortal;

use App\Services\AffiliatePortal\AffiliateFetch;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/** "Refresh" on My deals and My applications: 5 times a minute per affiliate. */
class FetchController extends PortalController
{
    public const PER_MINUTE = 5;

    public function __invoke(Request $request, AffiliateFetch $fetch)
    {
        $account = $this->account();
        $key = 'portal-fetch:' . $account->id;

        if (RateLimiter::tooManyAttempts($key, self::PER_MINUTE)) {
            $seconds = RateLimiter::availableIn($key);

            return back()->with('error', "You can refresh " . self::PER_MINUTE . " times a minute. Try again in {$seconds} " . Str::plural('second', $seconds) . '.');
        }
        RateLimiter::hit($key, 60);

        if (!$account->affiliate) {
            return back();
        }

        try {
            $result = $fetch->forAffiliate($account->affiliate);
        } catch (\Throwable $e) {
            Log::warning('Affiliate portal refresh failed', ['account' => $account->id, 'error' => $e->getMessage()]);

            return back()->with('error', "We couldn't reach our deal system just now. Please try again in a minute.");
        }

        $parts = array_filter([
            $result['added'] ? $result['added'] . ' new ' . Str::plural('deal', $result['added']) : null,
            $result['links'] ? $result['links'] . ' new ' . Str::plural('lead', $result['links']) . ' from your link' : null,
            $result['signed'] ? $result['signed'] . ' newly signed ' . Str::plural('application', $result['signed']) : null,
        ]);

        return back()->with('success', $parts ? 'Up to date: ' . implode(', ', $parts) . '.' : 'Up to date. Nothing new since your last refresh.');
    }
}
