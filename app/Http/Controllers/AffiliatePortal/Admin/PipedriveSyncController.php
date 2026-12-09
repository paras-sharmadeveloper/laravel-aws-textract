<?php

namespace App\Http\Controllers\AffiliatePortal\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\AffiliatePortal\FetchAllFromPipedrive;
use App\Services\AffiliatePortal\Pipedrive\PipedriveClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/** Admin → Pipedrive sync: one button to bring every Merchants deal in, and what is still missing. */
class PipedriveSyncController extends Controller
{
    public function index(PipedriveClient $api)
    {
        return view('affiliate-portal.admin.pipedrive-sync', [
            'configured' => $api->configured(),
            'fetch' => Cache::get(FetchAllFromPipedrive::CACHE_KEY),
        ]);
    }

    public function fetch(Request $request, PipedriveClient $api)
    {
        if (!$api->configured()) {
            return back()->with('error', 'Pipedrive sync is off. Set AFFILIATE_PORTAL_PIPEDRIVE_SYNC=true and the Pipedrive API key first.');
        }

        $state = Cache::get(FetchAllFromPipedrive::CACHE_KEY);
        if (($state['state'] ?? null) === 'running' && now()->diffInMinutes($state['started_at'] ?? now()) < 15) {
            return back()->with('success', 'A fetch is already running. This page shows the result when it ends.');
        }

        Cache::forever(FetchAllFromPipedrive::CACHE_KEY, ['state' => 'queued', 'started_at' => now()->toIso8601String(), 'requested_by' => $request->user()?->name]
            + array_intersect_key($state ?? [], array_flip(['counts', 'report', 'finished_at'])));
        FetchAllFromPipedrive::dispatch($request->user()?->name);

        return back()->with('success', 'Fetching all leads from Pipedrive. This takes a minute or two.');
    }
}
