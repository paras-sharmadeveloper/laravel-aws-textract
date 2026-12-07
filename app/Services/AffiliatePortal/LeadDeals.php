<?php

namespace App\Services\AffiliatePortal;

use App\Models\AffiliatePortal\Deal;
use App\Models\Lead;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Leads that came in through an affiliate's link (the old upload form, `leads` table)
 * get a portal deal so they show on the affiliate's My deals board.
 *
 * - The form already took the documents, so the deal starts in Docs In.
 * - The old lead flow creates the Pipedrive deal itself. The portal deal only copies
 *   that deal id (for stage and commission sync) and is never pushed to Pipedrive.
 */
class LeadDeals
{
    public const SOURCE = 'affiliate_link';

    /** Bring in one affiliate's leads; used when My deals opens. Never throws. */
    public function importFor(int $affiliateId): int
    {
        return $this->safely(fn() => $this->import(Lead::where('affiliate_id', $affiliateId)));
    }

    /** Every affiliate's leads; used by the scheduled sync. */
    public function importAll(): int
    {
        return $this->safely(fn() => $this->import(Lead::whereNotNull('affiliate_id')));
    }

    private function import($leads): int
    {
        $created = 0;

        // Leads that do not have a portal deal yet (a deal the affiliate removed stays removed)
        $leads->clone()
            ->whereNotIn('id', Deal::withTrashed()->whereNotNull('lead_id')->select('lead_id'))
            ->orderBy('id')
            ->chunkById(200, function (Collection $chunk) use (&$created) {
                foreach ($chunk as $lead) {
                    $created += $this->create($lead) ? 1 : 0;
                }
            });

        $this->linkPipedrive($leads);

        return $created;
    }

    private function create(Lead $lead): bool
    {
        return DB::transaction(function () use ($lead) {
            if (Deal::withTrashed()->where('lead_id', $lead->id)->lockForUpdate()->exists()) {
                return false;
            }

            // The Pipedrive sync already brought this deal in: mark that card as this lead's
            if ($existing = $this->cardFor($lead->pipedrive_deal_id)) {
                $existing->forceFill(['lead_id' => $lead->id])->save();

                return false;
            }

            [$first, $last] = $this->splitName((string) $lead->owner_name);
            $at = $lead->created_at ?? now();

            $deal = new Deal();
            $deal->forceFill([
                'affiliate_id' => $lead->affiliate_id,
                'lead_id' => $lead->id,
                'source' => self::SOURCE,
                'business_name' => (string) $lead->business_name ?: 'Unnamed business',
                'address' => '',
                'business_type' => '',
                'locations' => max(1, (int) $lead->locations),
                'new_location' => (bool) $lead->new_location,
                'owner_first_name' => $first,
                'owner_last_name' => $last,
                'owner_phone' => (string) $lead->phone,
                'owner_email' => (string) $lead->email,
                'stage' => 'docs_in',
                'stage_changed_at' => $at,
                'waiting_on_affiliate' => false,
                'pipedrive_deal_id' => $this->freeDealId($lead->pipedrive_deal_id),
                'created_at' => $at,
                'updated_at' => $at,
            ]);
            $deal->timestamps = false;
            $deal->save();

            $deal->events()->create(['stage' => 'referred', 'occurred_at' => $at]);
            $deal->events()->create(['stage' => 'docs_in', 'occurred_at' => $at]);

            return true;
        });
    }

    /** The Pipedrive deal shows up a few minutes after the lead; copy it across once it does. */
    private function linkPipedrive($leads): void
    {
        Deal::whereNotNull('lead_id')->whereNull('pipedrive_deal_id')
            ->whereIn('lead_id', $leads->clone()->whereNotNull('pipedrive_deal_id')->select('id'))
            ->get()
            ->each(function (Deal $deal) {
                $pipedriveId = Lead::whereKey($deal->lead_id)->value('pipedrive_deal_id');

                if ($id = $this->freeDealId($pipedriveId)) {
                    $deal->forceFill(['pipedrive_deal_id' => $id])->save();
                } elseif ($card = $this->cardFor($pipedriveId)) {
                    // The Pipedrive sync made a card for the same deal first: keep that one
                    DB::transaction(function () use ($deal, $card) {
                        $leadId = $deal->lead_id;
                        $deal->events()->delete();
                        $deal->forceDelete();
                        $card->forceFill(['lead_id' => $leadId])->save();
                    });
                }
            });
    }

    /** The card the Pipedrive sync made for this deal, when no lead claims it yet. */
    private function cardFor($pipedriveId): ?Deal
    {
        return $pipedriveId ? Deal::withTrashed()->where('pipedrive_deal_id', $pipedriveId)->whereNull('lead_id')
            ->where('source', \App\Services\AffiliatePortal\Pipedrive\DealImporter::SOURCE)->first() : null;
    }

    /** A Pipedrive deal belongs to one portal deal only. */
    private function freeDealId($id): ?int
    {
        return $id && !Deal::withTrashed()->where('pipedrive_deal_id', $id)->exists() ? (int) $id : null;
    }

    private function splitName(string $name): array
    {
        $parts = preg_split('/\s+/', trim($name), 2) ?: [];

        return [$parts[0] ?? '', $parts[1] ?? ''];
    }

    private function safely(callable $run): int
    {
        try {
            return $run();
        } catch (\Throwable $e) {
            Log::warning('Affiliate portal: importing link leads failed', ['error' => $e->getMessage()]);

            return 0;
        }
    }
}
