<?php

namespace App\Services\AffiliatePortal;

use App\Models\Affiliate;
use App\Models\AffiliatePortal\Deal;
use App\Models\MerchantApplication\Application;
use App\Services\AffiliatePortal\Pipedrive\CommissionSync;
use App\Services\AffiliatePortal\Pipedrive\DealImporter;
use App\Services\AffiliatePortal\Pipedrive\DealPuller;
use App\Services\AffiliatePortal\Pipedrive\PipedriveClient;
use App\Services\MerchantApplication\ApplicationService;

/**
 * The affiliate's own "Refresh" button (My deals and My applications): only this affiliate's
 * data is brought up to date, right away.
 *  - applications waiting for a signature: asked of GHL again
 *  - leads from their link: put on the board
 *  - Pipedrive Merchants deals credited to them (open, won and lost): new ones added, the rest
 *    refreshed, lost ones moved to Lost, deleted ones taken off
 */
class AffiliateFetch
{
    /** Applications waiting to be signed that are asked of GHL per refresh */
    private const SIGNATURE_CHECKS = 10;

    public function __construct(
        private PipedriveClient $api,
        private DealPuller $puller,
        private DealImporter $importer,
        private CommissionSync $commissions,
        private LeadDeals $leads,
        private ApplicationService $applications,
    ) {}

    /** @return array{signed: int, links: int, added: int, updated: int} */
    public function forAffiliate(Affiliate $affiliate): array
    {
        $result = ['signed' => 0, 'links' => 0, 'added' => 0, 'updated' => 0];

        // 1. Applications sent for signature: did the merchant sign?
        Application::where('affiliate_id', $affiliate->id)->whereNull('signed_at')->whereNotNull('ghl_document_id')
            ->latest('id')->limit(self::SIGNATURE_CHECKS)->get()
            ->each(function (Application $application) use (&$result) {
                if ($this->applications->refreshSignature($application, force: true)->isSigned()) {
                    $result['signed']++;
                }
            });

        // Agreements of the deals they submitted themselves
        Deal::where('affiliate_id', $affiliate->id)->whereIn('agreement_status', ['sending', 'sent'])->latest('id')->limit(self::SIGNATURE_CHECKS)->get()
            ->each(fn(Deal $deal) => app(DealAgreement::class)->check($deal));

        // 2. Leads from the affiliate's link
        $result['links'] = $this->leads->importFor($affiliate->id);

        if (!$this->api->configured()) {
            return $result;
        }

        // 3. Pipedrive deals credited to this affiliate
        $seen = [];
        foreach (DealImporter::STATUSES as $status) {
            $start = 0;
            do {
                [$rows, $pagination] = $this->api->page('/deals', ['status' => $status, 'start' => $start, 'limit' => 500]);

                foreach ($rows as $row) {
                    if (!$this->importer->inScope($row)) {
                        continue;
                    }
                    $card = Deal::withTrashed()->where('pipedrive_deal_id', $row['id'])->first();

                    if (($card?->affiliate_id ?? $this->commissions->affiliateIdFor($row)) !== $affiliate->id) {
                        continue;
                    }

                    $seen[] = (int) $row['id'];
                    $this->puller->apply($row);
                    $result[$card ? 'updated' : 'added']++;
                }

                $start = $pagination['next_start'] ?? 0;
            } while (!empty($pagination['more_items_in_collection']));
        }

        // Their cards Pipedrive no longer lists as open, won or lost (deleted, another pipeline): read one by one
        Deal::where('affiliate_id', $affiliate->id)->whereNotNull('pipedrive_deal_id')->whereNotIn('stage', ['funded', 'lost'])
            ->whereNotIn('pipedrive_deal_id', $seen ?: [0])->pluck('pipedrive_deal_id')
            ->each(function ($id) use (&$result) {
                $this->puller->pull((int) $id);
                $result['updated']++;
            });

        return $result;
    }
}
