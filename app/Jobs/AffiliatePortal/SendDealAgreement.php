<?php

namespace App\Jobs\AffiliatePortal;

use App\Models\AffiliatePortal\Deal;
use App\Services\AffiliatePortal\DealAgreement;
use App\Services\AffiliatePortal\Pipedrive\DealPusher;
use App\Services\AffiliatePortal\Pipedrive\PipedriveClient;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Sends the PandaDoc agreement of a deal just submitted from the portal. */
class SendDealAgreement implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public int $timeout = 180;

    public function __construct(public int $dealId)
    {
        $this->afterCommit();
    }

    public function backoff(): array
    {
        return [60, 300];
    }

    public function handle(DealAgreement $agreements, DealPusher $pusher, PipedriveClient $pipedrive): void
    {
        if (!$deal = Deal::find($this->dealId)) {
            return;
        }

        // The agreement carries the Pipedrive deal id, so the deal is made first (once, whichever
        // job gets there first). Pipedrive being down never holds the agreement back.
        if (!$deal->pipedrive_deal_id && $pipedrive->configured()) {
            try {
                $pusher->push($deal);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        $agreements->send($deal);
    }
}
