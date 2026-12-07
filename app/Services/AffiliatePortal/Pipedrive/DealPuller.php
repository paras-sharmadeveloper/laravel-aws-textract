<?php

namespace App\Services\AffiliatePortal\Pipedrive;

use App\Models\AffiliatePortal\Deal;
use App\Services\AffiliatePortal\DealService;

/**
 * Pipedrive → portal: moves the kanban card to the column mapped to the deal's Pipedrive
 * stage, and turns won deals into commissions.
 */
class DealPuller
{
    public function __construct(private PipedriveClient $api, private DealService $deals, private CommissionSync $commissions) {}

    /** Fetch one Pipedrive deal and apply it. Used by the webhook. */
    public function pull(int $pipedriveDealId): void
    {
        $data = $this->api->get("/deals/{$pipedriveDealId}");

        if ($data) {
            $this->apply($data);
        }
    }

    /** Refresh every linked portal deal that is not funded yet. Used by the scheduled sync. */
    public function pullOpen(): int
    {
        $count = 0;

        Deal::whereNotNull('pipedrive_deal_id')->where('stage', '!=', 'funded')->orderBy('id')
            ->each(function (Deal $deal) use (&$count) {
                $this->pull($deal->pipedrive_deal_id);
                $count++;
            });

        return $count;
    }

    public function apply(array $data): void
    {
        $deal = Deal::where('pipedrive_deal_id', $data['id'] ?? 0)->first();

        if ($deal && ($stage = $this->targetStage($data)) && $stage !== $deal->stage) {
            $this->deals->moveTo($deal, $stage);
        }

        $this->commissions->fromDeal($data);
    }

    /** The kanban column for a Pipedrive deal, or null to leave the card where it is. */
    public function targetStage(array $data): ?string
    {
        if (($data['status'] ?? null) === 'won') {
            return 'funded';
        }

        // [TODO] Lost or deleted deals in Pipedrive: what the portal card should show is not decided.
        if (($data['status'] ?? 'open') !== 'open' || (int) ($data['pipeline_id'] ?? 0) !== (int) config('affiliate-portal-pipedrive.pipeline_id')) {
            return null;
        }

        return config('affiliate-portal-pipedrive.stage_map')[(int) ($data['stage_id'] ?? 0)] ?? null;
    }
}
