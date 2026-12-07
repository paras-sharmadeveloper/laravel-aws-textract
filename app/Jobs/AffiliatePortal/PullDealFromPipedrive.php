<?php

namespace App\Jobs\AffiliatePortal;

use App\Services\AffiliatePortal\Pipedrive\DealPuller;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** A Pipedrive webhook said this deal changed: fetch it fresh and apply it to the portal. */
class PullDealFromPipedrive implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public function __construct(public int $pipedriveDealId) {}

    public function backoff(): array
    {
        return [30, 120];
    }

    public function handle(DealPuller $puller): void
    {
        $puller->pull($this->pipedriveDealId);
    }
}
