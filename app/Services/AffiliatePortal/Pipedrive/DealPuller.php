<?php

namespace App\Services\AffiliatePortal\Pipedrive;

use App\Models\AffiliatePortal\Deal;
use App\Services\AffiliatePortal\DealService;

/**
 * Pipedrive → portal: brings in the affiliates' Merchants deals (open, won and lost), moves each
 * card to the column mapped to its Pipedrive stage (won → Funded, lost → Lost), hides deleted
 * deals, and turns won deals into commissions.
 */
class DealPuller
{
    public function __construct(private PipedriveClient $api, private DealService $deals, private CommissionSync $commissions, private DealImporter $importer) {}

    /** Fetch one Pipedrive deal and apply it. Used by the webhook. */
    public function pull(int $pipedriveDealId): void
    {
        try {
            $data = $this->api->get("/deals/{$pipedriveDealId}");
        } catch (PipedriveNotFound) {
            // Deleted for good in Pipedrive: the card leaves the board like a deleted deal
            $deal = Deal::where('pipedrive_deal_id', $pipedriveDealId)->first();
            $deal?->delete();

            return;
        }

        if ($data) {
            $this->apply($data);
        }
    }

    /**
     * Every open, won and lost Merchants deal: new ones become cards for the matching affiliate,
     * known ones are refreshed. Returns the Pipedrive ids it saw.
     */
    public function importAll(): array
    {
        $seen = [];

        foreach (DealImporter::STATUSES as $status) {
            $start = 0;
            do {
                [$rows, $pagination] = $this->api->page('/deals', ['status' => $status, 'start' => $start, 'limit' => 500]);

                foreach ($rows as $row) {
                    if ($this->importer->inScope($row)) {
                        $seen[] = (int) $row['id'];
                        $this->apply($row);
                    }
                }

                $start = $pagination['next_start'] ?? 0;
            } while (!empty($pagination['more_items_in_collection']));
        }

        return $seen;
    }

    /** Refresh every linked portal deal that is not funded or lost yet. Used by the scheduled sync. */
    public function pullOpen(array $skip = []): int
    {
        $count = 0;

        Deal::whereNotNull('pipedrive_deal_id')->whereNotIn('stage', ['funded', 'lost'])->whereNotIn('pipedrive_deal_id', $skip ?: [0])->orderBy('id')
            ->each(function (Deal $deal) use (&$count) {
                // One deal that fails must not stop the others from refreshing
                try {
                    $this->pull($deal->pipedrive_deal_id);
                    $count++;
                } catch (\Throwable $e) {
                    report($e);
                }
            });

        return $count;
    }

    public function apply(array $data): void
    {
        $deal = Deal::withTrashed()->where('pipedrive_deal_id', $data['id'] ?? 0)->first();

        if (!$deal && $this->importer->inScope($data)) {
            $deal = $this->importer->create($data, $this->targetStage($data) ?? 'docs_in');
        } elseif ($deal) {
            $this->show($deal, $data);
        }

        $this->commissions->fromDeal($data);
    }

    /** Deleted deals leave the board; lost ones move to Lost; one that is reopened or won comes back. */
    private function show(Deal $deal, array $data): void
    {
        if (($data['status'] ?? null) === 'deleted' || !empty($data['deleted'])) {
            if (!$deal->trashed()) {
                $deal->delete();
            }

            return;
        }

        if ($deal->trashed()) {
            if (!$this->importer->inScope($data)) {
                return;
            }
            $deal->restore();
        }

        $this->importer->refresh($deal, $data);

        if (($stage = $this->targetStage($data)) && $stage !== $deal->stage) {
            $this->deals->moveTo($deal, $stage);
        }
    }

    /** The kanban column for a Pipedrive deal, or null to leave the card where it is. */
    public function targetStage(array $data): ?string
    {
        if (($data['status'] ?? null) === 'won') {
            return 'funded';
        }

        if (($data['status'] ?? null) === 'lost') {
            return 'lost';
        }

        // Other pipelines leave the card where it is
        if (($data['status'] ?? 'open') !== 'open' || (int) ($data['pipeline_id'] ?? 0) !== (int) config('affiliate-portal-pipedrive.pipeline_id')) {
            return null;
        }

        return config('affiliate-portal-pipedrive.stage_map')[(int) ($data['stage_id'] ?? 0)] ?? null;
    }
}
