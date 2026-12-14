<?php

namespace App\Services\AffiliatePortal\Pipedrive;

use App\Models\AffiliatePortal\Deal;
use App\Models\MerchantApplication\Application;
use App\Services\MerchantApplication\PandaDocService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Puts the PandaDoc agreement PDF in the files of its Pipedrive deal, each copy once.
 *  - portal deals: the agreement as sent, then the signed one
 *  - merchant applications: the signed one (their Pipedrive deal only exists after signing)
 * Failures are thrown, so the queued job that called this tries again.
 */
class AgreementFiles
{
    public function __construct(private PipedriveClient $api, private PandaDocService $pandadoc) {}

    /** Called by DealPusher, which holds the deal's lock. */
    public function attachForDeal(Deal $deal): void
    {
        $column = ['sent' => 'agreement_file_id', 'signed' => 'agreement_signed_file_id'][$deal->agreement_status] ?? null;

        if ($column && !$deal->{$column} && $deal->pipedrive_deal_id && $deal->agreement_document_id) {
            $id = $this->attach((int) $deal->pipedrive_deal_id, $deal->agreement_document_id, $deal->business_name, $deal->agreement_status);
            $deal->forceFill([$column => $id])->save();
        }
    }

    public function attachForApplication(Application $application): void
    {
        Cache::lock("merchant-application:agreement-file:{$application->id}", 120)->block(30, function () use ($application) {
            $application->refresh();

            if ($application->agreement_provider === 'pandadoc' && $application->isSigned() && $application->ghl_document_id
                && $application->pipedrive_deal_id && !$application->agreement_signed_file_id) {
                $id = $this->attach((int) $application->pipedrive_deal_id, $application->ghl_document_id, $application->business_name, 'signed');
                $application->forceFill(['agreement_signed_file_id' => $id])->save();
            }
        });
    }

    private function attach(int $dealId, string $documentId, string $business, string $state): int
    {
        return $this->api->attachFile($dealId, $this->pandadoc->download($documentId), "agreement-{$state}-" . (Str::slug($business) ?: 'merchant') . '.pdf')
            ?? throw new \RuntimeException('Pipedrive did not return a file id for the agreement.');
    }
}
