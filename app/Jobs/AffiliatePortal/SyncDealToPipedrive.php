<?php

namespace App\Jobs\AffiliatePortal;

use App\Models\AffiliatePortal\Deal;
use App\Services\AffiliatePortal\Pipedrive\DealPusher;
use App\Services\AffiliatePortal\Pipedrive\PipedriveClient;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Creates the portal deal in Pipedrive (once) and sends any documents not sent yet.
 * Dispatched when a deal is submitted and again when it reaches Docs In; the scheduled
 * sync retries anything that failed.
 */
class SyncDealToPipedrive implements ShouldQueue, ShouldBeUniqueUntilProcessing
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 5;

    public int $timeout = 300;

    public function __construct(public int $dealId)
    {
        $this->afterCommit();
    }

    public static function dispatchFor(Deal $deal): void
    {
        if (app(PipedriveClient::class)->configured()) {
            static::dispatch($deal->id);
        }
    }

    public function uniqueId(): string
    {
        return (string) $this->dealId;
    }

    public function backoff(): array
    {
        return [60, 300, 900, 3600];
    }

    public function handle(DealPusher $pusher): void
    {
        if ($deal = Deal::find($this->dealId)) {
            $pusher->push($deal);
        }
    }
}
