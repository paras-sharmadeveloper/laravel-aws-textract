<?php

namespace App\Services\AffiliatePortal;

use App\Jobs\AffiliatePortal\SendDealAgreement;
use App\Jobs\AffiliatePortal\SyncDealToPipedrive;
use App\Models\AffiliatePortal\Deal;
use App\Models\MerchantApplication\Application;
use App\Services\MerchantApplication\BusinessSearchService;
use App\Services\MerchantApplication\PandaDocException;
use App\Services\MerchantApplication\PandaDocService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;

/**
 * The PandaDoc agreement of a deal the affiliate submitted from the portal. It is the same
 * template as the merchant application's, emailed to the owner by PandaDoc. The state is kept
 * on the deal (agreement_* columns); the deal's kanban stage is not touched.
 */
class DealAgreement
{
    /** The document can no longer be signed: a new one is needed */
    private const DEAD = [
        'document.declined' => 'The owner declined the agreement.',
        'document.voided' => 'The agreement expired or was voided.',
    ];

    public function __construct(private PandaDocService $pandadoc) {}

    public function enabled(): bool
    {
        return config('merchant-application.agreement_provider') === 'pandadoc' && $this->pandadoc->configured();
    }

    /** A new portal deal: the agreement goes out in the background. */
    public function queue(Deal $deal): void
    {
        if ($this->enabled() && $deal->agreement_status === null) {
            $deal->forceFill(['agreement_status' => 'sending', 'agreement_started_at' => now()])->save();
            SendDealAgreement::dispatch($deal->id);
        }
    }

    /** Is there an agreement to send (never sent, failed, or the owner's email was corrected)? */
    public function canSend(Deal $deal): bool
    {
        return $this->enabled()
            && $deal->source === 'portal'
            && in_array($deal->stage, ['referred', 'docs_in'], true)
            && filled($deal->owner_email)
            && (in_array($deal->agreement_status, [null, 'failed'], true) || $this->emailChanged($deal));
    }

    /**
     * Make and send the agreement. Safe to call again: one that was sent is never sent twice.
     * Waits a few seconds for PandaDoc; when it needs longer the deal stays "sending" and the
     * scheduled check finishes it. A failure is saved on the deal and thrown.
     */
    public function send(Deal $deal): Deal
    {
        Cache::lock("affiliate-portal:agreement:{$deal->id}", 120)->block(30, function () use ($deal) {
            $deal->refresh();

            if (!$this->canSend($deal) && $deal->agreement_status !== 'sending') {
                return;
            }

            if ($this->emailChanged($deal)) {
                $deal->forceFill(['agreement_document_id' => null, 'agreement_sign_url' => null, 'agreement_sent_at' => null, 'agreement_file_id' => null]);
            }

            try {
                if (!$deal->agreement_document_id) {
                    $documentId = $this->pandadoc->createAgreement($this->asApplication($deal));
                    $deal->forceFill(['agreement_document_id' => $documentId, 'agreement_email' => $deal->owner_email]);
                }
                $deal->forceFill(['agreement_status' => 'sending', 'agreement_started_at' => now(), 'agreement_error' => null])->save();
            } catch (PandaDocException $e) {
                $this->fail($deal, $e->getMessage());

                throw $e;
            }

            $this->read($deal);
            for ($i = 0; $deal->agreement_status === 'sending' && $i < config('merchant-application.pandadoc.wait_seconds'); $i++) {
                Sleep::for(1)->second();
                $this->read($deal);
            }
        });

        return $deal;
    }

    /** Ask PandaDoc where the agreement is; a finished draft is sent from here. Never throws. */
    public function check(Deal $deal): Deal
    {
        // Being sent at this moment: that call reads the state itself
        Cache::lock("affiliate-portal:agreement:{$deal->id}", 60)->get(function () use ($deal) {
            $deal->refresh();

            if ($deal->agreement_document_id && in_array($deal->agreement_status, ['sending', 'sent'], true)) {
                $this->read($deal);
            }
        });

        return $deal;
    }

    /** PandaDoc webhook: the deals these documents belong to. */
    public function checkDocuments(iterable $documentIds): void
    {
        Deal::whereIn('agreement_document_id', collect($documentIds))->whereIn('agreement_status', ['sending', 'sent'])
            ->get()->each(fn(Deal $deal) => $this->check($deal));
    }

    private function read(Deal $deal): void
    {
        try {
            $state = $this->pandadoc->agreementStatus($deal->agreement_document_id, $deal->agreement_sign_url);
        } catch (\Throwable $e) {
            Log::info('Portal agreement status check failed', ['deal' => $deal->id, 'error' => $e->getMessage()]);

            return;
        }

        if ($state['send_refused'] ?? false) {
            // The draft is kept: "Resend" tries the send again
            $this->fail($deal, 'PandaDoc refused to send the document.');

            return;
        }

        if ($state['failed'] || isset(self::DEAD[$state['status']])) {
            $deal->forceFill(['agreement_document_id' => null, 'agreement_sign_url' => null, 'agreement_sent_at' => null, 'agreement_file_id' => null]);
            $this->fail($deal, self::DEAD[$state['status']] ?? 'PandaDoc could not create the document.');

            return;
        }

        $before = $deal->agreement_status;
        $deal->agreement_sign_url = $state['sign_url'] ?: $deal->agreement_sign_url;

        if ($state['signed']) {
            $deal->forceFill(['agreement_status' => 'signed', 'agreement_signed_at' => now(), 'agreement_sent_at' => $deal->agreement_sent_at ?? now()]);
        } elseif ($state['found'] && !in_array($state['status'], ['document.uploaded', 'document.draft'], true)) {
            $deal->forceFill(['agreement_status' => 'sent', 'agreement_sent_at' => $deal->agreement_sent_at ?? now()]);
        }

        $deal->save();

        // Sent or signed just now: the PDF goes onto the Pipedrive deal
        if ($deal->agreement_status !== $before) {
            SyncDealToPipedrive::dispatchFor($deal);
        }
    }

    private function fail(Deal $deal, string $error): void
    {
        $deal->forceFill(['agreement_status' => 'failed', 'agreement_error' => Str::limit($error, 490)])->save();
    }

    private function emailChanged(Deal $deal): bool
    {
        return $deal->agreement_status === 'sent'
            && Str::lower(trim((string) $deal->agreement_email)) !== Str::lower(trim((string) $deal->owner_email));
    }

    /** The deal in the shape the template is filled from. Never saved. */
    private function asApplication(Deal $deal): Application
    {
        [$street, $city, $state, $zip] = $this->addressParts((string) $deal->address);

        $application = new Application([
            'public_id' => "portal-deal-{$deal->id}",
            'business_name' => $deal->business_name,
            'address' => $deal->address,
            'street' => $street,
            'city' => $city,
            'state' => $state,
            'postal_code' => $zip,
            'owner_first_name' => $deal->owner_first_name,
            'owner_last_name' => $deal->owner_last_name,
            'owner_email' => $deal->owner_email,
            'owner_phone' => $deal->owner_phone,
        ]);
        $application->forceFill(['pipedrive_deal_id' => $deal->pipedrive_deal_id]);
        $application->setRelation('affiliate', $deal->affiliate);

        return $application;
    }

    /** "12 Court St, Brooklyn, NY 11201, USA" → ['12 Court St', 'Brooklyn', 'NY', '11201'] */
    private function addressParts(string $address): array
    {
        $parts = array_map('trim', explode(',', $address));
        $city = BusinessSearchService::cityFromAddress($address);

        foreach ($parts as $i => $part) {
            if ($i > 0 && preg_match('/^([A-Z]{2})(?:\s+(\d{5})(?:-\d{4})?)?$/', $part, $m)) {
                $street = implode(', ', array_slice($parts, 0, $city && $i > 1 ? $i - 1 : $i));

                return [$street, $city, $m[1], $m[2] ?? null];
            }
        }

        return [$address, null, null, null];
    }
}
