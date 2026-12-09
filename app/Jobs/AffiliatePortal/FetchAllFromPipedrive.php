<?php

namespace App\Jobs\AffiliatePortal;

use App\Services\AffiliatePortal\LeadDeals;
use App\Services\AffiliatePortal\Pipedrive\CommissionSync;
use App\Services\AffiliatePortal\Pipedrive\Coverage;
use App\Services\AffiliatePortal\Pipedrive\DealPuller;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Admin → Pipedrive sync → "Fetch all leads": brings every open and won Merchants deal onto
 * the affiliates' boards, refreshes the rest and the commissions, then records which deals
 * still aren't on a board and why. The page reads the result from the cache.
 */
class FetchAllFromPipedrive implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public const CACHE_KEY = 'affiliate-portal:pipedrive-fetch';

    public int $tries = 1;

    public int $timeout = 900;

    public int $uniqueFor = 900;

    public function __construct(public ?string $requestedBy = null) {}

    public function handle(LeadDeals $leads, DealPuller $puller, CommissionSync $commissions, Coverage $coverage): void
    {
        $state = ['state' => 'running', 'started_at' => now()->toIso8601String(), 'requested_by' => $this->requestedBy] + (Cache::get(self::CACHE_KEY) ?? []);
        Cache::forever(self::CACHE_KEY, $state);

        try {
            $counts = ['links' => $leads->importAll()];
            $seen = $puller->importAll();
            $counts['checked'] = count($seen);
            $counts['refreshed'] = $puller->pullOpen($seen);
            $counts['commissions'] = $commissions->syncAll();

            Cache::forever(self::CACHE_KEY, [
                'state' => 'done',
                'started_at' => $state['started_at'],
                'finished_at' => now()->toIso8601String(),
                'requested_by' => $this->requestedBy,
                'counts' => $counts,
                'report' => $coverage->report(['open', 'won']),
            ]);
        } catch (\Throwable $e) {
            Cache::forever(self::CACHE_KEY, ['state' => 'failed', 'finished_at' => now()->toIso8601String(), 'error' => Str::limit($e->getMessage(), 300)] + $state);
            report($e);
        }
    }
}
