<?php

namespace App\Console\Commands;

use App\Jobs\AffiliatePortal\SendDealAgreement;
use App\Jobs\AffiliatePortal\SyncDealToPipedrive;
use App\Jobs\MerchantApplication\PushApplicationToPipedrive;
use App\Models\AffiliatePortal\Deal;
use App\Models\MerchantApplication\Application;
use App\Services\AffiliatePortal\DealAgreement;
use Illuminate\Console\Command;

/**
 * Every few minutes: portal deals' agreements are checked in PandaDoc (sent? signed?), and
 * agreement PDFs that did not reach their Pipedrive deal yet are tried again.
 */
class CheckPortalAgreements extends Command
{
    protected $signature = 'portal:check-agreements';

    protected $description = 'Check the PandaDoc agreements of portal deals and put missing PDFs on their Pipedrive deals';

    public function handle(DealAgreement $agreements): int
    {
        if (!$agreements->enabled()) {
            return self::SUCCESS;
        }

        $open = Deal::whereIn('agreement_status', ['sending', 'sent'])->whereNotNull('agreement_document_id')
            ->where('agreement_started_at', '>=', now()->subDays(30))->inRandomOrder()->limit(20)->get();
        $open->each(fn(Deal $deal) => $agreements->check($deal));

        // Submitted, but the queued job never got to make the document
        Deal::where('agreement_status', 'sending')->whereNull('agreement_document_id')
            ->whereBetween('agreement_started_at', [now()->subDays(2), now()->subMinutes(10)])->limit(20)->get()
            ->each(fn(Deal $deal) => SendDealAgreement::dispatch($deal->id));

        // Agreement PDFs still missing in Pipedrive, and signed deals not moved to App Signed there yet
        Deal::where('agreement_started_at', '>=', now()->subDays(30))
            ->where(fn($q) => $q->where(fn($q) => $q->where('agreement_status', 'sent')->whereNull('agreement_file_id'))
                ->orWhere(fn($q) => $q->where('agreement_status', 'signed')->where(fn($q) => $q->whereNull('agreement_signed_file_id')->orWhereNull('agreement_moved_at'))))
            ->limit(20)->get()
            ->each(fn(Deal $deal) => SyncDealToPipedrive::dispatchFor($deal));

        // Only recent signatures, so agreements from before this existed are left alone
        Application::where('agreement_provider', 'pandadoc')->where('signed_at', '>=', now()->subDays(2))
            ->whereNotNull('pipedrive_deal_id')->whereNull('agreement_signed_file_id')->limit(20)->get()
            ->each(fn(Application $application) => PushApplicationToPipedrive::dispatchFor($application));

        $this->info("Checked {$open->count()} portal agreement(s).");

        return self::SUCCESS;
    }
}
