<?php

namespace App\Services\AffiliatePortal;

use App\Models\AffiliatePortal\Deal;
use App\Models\AffiliatePortal\DealDocument;
use App\Models\AffiliatePortal\PortalNotification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DealService
{
    public function create(int $affiliateId, array $data): Deal
    {
        return DB::transaction(function () use ($affiliateId, $data) {
            $deal = Deal::create($data + [
                'affiliate_id' => $affiliateId,
                'source' => 'portal',
                'stage' => 'referred',
                'stage_changed_at' => now(),
            ]);

            $deal->events()->create(['stage' => 'referred', 'occurred_at' => now()]);

            return $deal;
        });
    }

    /**
     * Move a deal to another kanban column, record it on the timeline and tell the affiliate.
     * [TODO] Who calls this for stages after Docs In (admin screen, Pipedrive webhook) is still open.
     */
    public function moveTo(Deal $deal, string $stage, bool $waitingOnAffiliate = false): Deal
    {
        abort_unless(array_key_exists($stage, Deal::STAGES), 422, 'Unknown stage.');

        if ($deal->stage === $stage) {
            $deal->update(['waiting_on_affiliate' => $waitingOnAffiliate]);

            return $deal;
        }

        DB::transaction(function () use ($deal, $stage, $waitingOnAffiliate) {
            $deal->update(['stage' => $stage, 'stage_changed_at' => now(), 'waiting_on_affiliate' => $waitingOnAffiliate]);
            $deal->events()->create(['stage' => $stage, 'occurred_at' => now()]);
            if ($stage !== 'referred' && !$deal->needsDocuments()) \App\Support\AffiliatePortal\DocumentsPending::clear($deal);
            if ($stage === 'docs_in') \App\Jobs\AffiliatePortal\SyncDealToPipedrive::dispatchFor($deal);

            if ($deal->affiliate_id) {
                PortalNotification::create([
                    'affiliate_id' => $deal->affiliate_id,
                    'portal_deal_id' => $deal->id,
                    'title' => "{$deal->business_name} moved to {$deal->stageLabel()}",
                    'body' => $deal->nextStep(),
                    'waiting_on_you' => $waitingOnAffiliate,
                ]);
            }
        });

        return $deal;
    }

    /**
     * Store one uploaded file on the deal. Checks the slot, the file type and the slot's file limit.
     */
    public function addDocument(Deal $deal, string $category, UploadedFile $file, string $uploadedBy = 'affiliate'): DealDocument
    {
        $slot = DealDocument::CATEGORIES[$category] ?? null;

        if (!$slot) {
            throw ValidationException::withMessages(['category' => 'Choose where this file belongs.']);
        }

        $ext = Str::lower($file->getClientOriginalExtension());

        if (!in_array($ext, $slot['ext'], true)) {
            throw ValidationException::withMessages(['file' => 'This file type is not accepted here. Use ' . Str::upper(implode(', ', array_unique(array_diff($slot['ext'], ['jpeg', 'heif'])))) . '.']);
        }

        if ($deal->documents()->where('category', $category)->count() >= $slot['max']) {
            throw ValidationException::withMessages(['file' => "{$slot['label']} already has the most files allowed. Remove one first."]);
        }

        $disk = config('affiliate-portal.disk');
        $path = $file->storeAs("affiliate-portal/deals/{$deal->id}", Str::uuid() . '.' . $ext, $disk);

        if (!$path) {
            throw ValidationException::withMessages(['file' => 'The file could not be saved. Please try again.']);
        }

        return $deal->documents()->create([
            'category' => $category,
            'original_name' => Str::limit($file->getClientOriginalName(), 250, ''),
            'disk' => $disk,
            'path' => $path,
            'size' => $file->getSize(),
            'mime' => $file->getMimeType(),
            'uploaded_by' => $uploadedBy,
        ]);
    }

    public function removeDocument(DealDocument $document): void
    {
        Storage::disk($document->disk)->delete($document->path);
        $document->delete();
    }

    /**
     * "Submit documents": unlocks only when every required slot is full, then the deal moves to Docs In.
     */
    public function submitDocuments(Deal $deal): Deal
    {
        $deal->load('documents');

        if (!$deal->hasAllRequiredDocuments()) {
            throw ValidationException::withMessages([
                'documents' => "Upload all required documents first ({$deal->requiredUploaded()} of {$deal->requiredTotal()}).",
            ]);
        }

        $deal->update(['documents_method' => 'now']);

        if ($deal->stage === 'referred') {
            return $this->moveTo($deal, 'docs_in');
        }

        // Signed before the documents came in: the stage stays, the files go to Pipedrive now
        \App\Support\AffiliatePortal\DocumentsPending::clear($deal);
        \App\Jobs\AffiliatePortal\SyncDealToPipedrive::dispatchFor($deal);

        return $deal;
    }

    /**
     * Create (or replace) the owner's secure upload link. Only the hash is stored.
     * [TODO] Sending by text is pending an SMS provider; the link is emailed for now.
     */
    public function issueOwnerLink(Deal $deal): string
    {
        $token = Str::random(40);

        $deal->update([
            'documents_method' => 'link',
            'owner_link_token' => hash('sha256', $token),
            'owner_link_sent_at' => now(),
            'owner_link_opened_at' => null,
        ]);

        return $token;
    }

    public static function findByOwnerToken(string $token): ?Deal
    {
        return strlen($token) === 40 ? Deal::where('owner_link_token', hash('sha256', $token))->first() : null;
    }

    /**
     * Has another affiliate (or this one) already sent this business?
     */
    public function alreadySubmitted(?string $placeId, ?int $ignoreDealId = null): bool
    {
        return $placeId && Deal::where('place_id', $placeId)->when($ignoreDealId, fn($q) => $q->whereKeyNot($ignoreDealId))->exists();
    }
}
