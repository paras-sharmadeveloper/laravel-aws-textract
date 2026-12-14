<?php

namespace App\Services\AffiliatePortal\Pipedrive;

use App\Models\AffiliatePortal\Deal;
use App\Services\AffiliatePortal\DealService;

/**
 * The owner signed the agreement of a portal deal: its Pipedrive deal moves to Merchants → App
 * Signed, and the card follows. Forward only (from Deal In or App Sent) and only once, so a deal
 * DPS has already taken further, closed, or moves back later is left where DPS put it.
 */
class SignedDealMover
{
    public function __construct(private PipedriveClient $api, private DealService $deals) {}

    /** Called by DealPusher, which holds the deal's lock. A failure is thrown and tried again. */
    public function move(Deal $deal): void
    {
        if ($deal->agreement_status !== 'signed' || $deal->agreement_moved_at || !$deal->pipedrive_deal_id) {
            return;
        }

        $signed = (int) config('merchant-application.pipedrive.stage_id');
        $row = $this->api->get("/deals/{$deal->pipedrive_deal_id}");
        $stage = (int) ($row['stage_id'] ?? 0);
        $open = ($row['status'] ?? null) === 'open'
            && (int) ($row['pipeline_id'] ?? 0) === (int) config('affiliate-portal-pipedrive.pipeline_id');

        if ($open && in_array($stage, $this->earlierStages(), true)) {
            $this->api->put("/deals/{$deal->pipedrive_deal_id}", ['stage_id' => $signed]);
            $stage = $signed;
        }

        $deal->forceFill(['agreement_moved_at' => now()])->save();

        if ($open && $stage === $signed && in_array($deal->stage, ['referred', 'docs_in', 'app_out'], true)) {
            $this->deals->moveTo($deal, 'app_signed');
        }
    }

    /** Deal In and App Sent: the stages the map puts before App Signed. */
    private function earlierStages(): array
    {
        return collect(config('affiliate-portal-pipedrive.stage_map'))
            ->filter(fn($column) => $column === null || $column === 'app_out')->keys()
            ->push((int) config('affiliate-portal-pipedrive.stage_id'))->map(fn($id) => (int) $id)->unique()->values()->all();
    }
}
