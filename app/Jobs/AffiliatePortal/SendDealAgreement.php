<?php

namespace App\Jobs\AffiliatePortal;

use App\Models\AffiliatePortal\Deal;
use App\Services\AffiliatePortal\DealAgreement;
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

    public function handle(DealAgreement $agreements): void
    {
        if ($deal = Deal::find($this->dealId)) {
            $agreements->send($deal);
        }
    }
}
