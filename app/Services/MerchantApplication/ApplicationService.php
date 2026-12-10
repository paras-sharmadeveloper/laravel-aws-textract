<?php

namespace App\Services\MerchantApplication;

use App\Jobs\PrepareUploadsJob;
use App\Models\Affiliate;
use App\Models\Lead;
use App\Models\MerchantApplication\Application;
use App\Models\MerchantApplication\ApplicationFile;
use App\Support\AffiliatePortal\PortalMailer;
use App\Support\UploadFields;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Saves the merchant application step by step:
 * Step 1 → GHL contact + agreement (Step 2) → signed → documents (Step 3) → existing lead pipeline.
 */
class ApplicationService
{
    public function __construct(
        private EligibilityService $eligibility,
        private GhlService $ghl,
        private DocumentStorage $storage,
        private PipedriveApplication $pipedrive,
        private PandaDocService $pandadoc,
    ) {}

    /**
     * Step 1: run all checks on the server, save the application, then prepare the agreement.
     * $input holds the validated form; $place comes from Google, never from the browser.
     * An existing unsigned application is updated instead (the applicant went back to Step 1).
     */
    public function saveBusiness(array $input, array $place, ?Affiliate $affiliate, ?Application $application = null): Application
    {
        $this->assertEligible($input, $place, $application?->ghl_contact_created ? $application->ghl_contact_id : null);

        $attributes = [
            'affiliate_id' => $affiliate?->id ?? $application?->affiliate_id,
            'place_id' => $place['place_id'],
            'business_name' => $place['name'],
            'address' => $place['address'],
            'street' => $place['street'],
            'city' => $place['city'],
            'state' => $place['state'],
            'postal_code' => $place['postal_code'],
            'latitude' => $place['latitude'],
            'longitude' => $place['longitude'],
            'google_rating' => $place['rating'],
            'google_types' => $place['types'],
            'google_type_label' => $place['type_label'],
            'establishment_type' => $input['establishment_type'],
            'locations' => $input['locations'],
            'owner_first_name' => $input['owner_first_name'],
            'owner_last_name' => $input['owner_last_name'],
            'owner_email' => Str::lower($input['owner_email']),
            'owner_phone' => $input['owner_phone'],
            'amount_requested' => $input['amount_requested'] ?? null,
            'status' => 'step1_done',
        ];

        if ($application) {
            // Changed details need a new agreement
            $application->update($attributes + ['ghl_document_id' => null, 'ghl_sign_url' => null, 'agreement_sent_at' => null, 'agreement_provider' => null]);
        } else {
            $application = Application::create($attributes);

            // Through an affiliate's link: the affiliate hears about it right away (once)
            if ($application->affiliate_id) {
                try {
                    \App\Jobs\MerchantApplication\SendApplicationAffiliateEmail::dispatch($application->id);
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        }

        $this->prepareAgreement($application);

        return $application;
    }

    /**
     * Create the GHL contact and send the agreement. A failure is saved on the application
     * (ghl_error) instead of thrown, so Step 2 can show it and offer "Try again".
     */
    public function prepareAgreement(Application $application): Application
    {
        if ($application->isSigned()) {
            return $application;
        }

        try {
            // PandaDoc: Step 1 is saved here and the document is made from it; no GHL contact
            if (config('merchant-application.agreement_provider') === 'pandadoc' || $application->agreement_provider === 'pandadoc') {
                return $this->preparePandaDocAgreement($application);
            }

            $contact = $this->ghl->upsertContact([
                'first_name' => $application->owner_first_name,
                'last_name' => $application->owner_last_name,
                'email' => $application->owner_email,
                'phone' => $application->owner_phone,
                'business_name' => $application->business_name,
                'street' => $application->street,
                'city' => $application->city,
                'state' => $application->state,
                'postal_code' => $application->postal_code,
                // Custom fields for the agreement's merge tags
                'dba' => $application->business_name,
                'establishment_type' => $application->establishment_type,
                'locations' => $application->locations,
                'representative' => $application->affiliate?->name ?? 'DPS Payments',
                'application_date' => $application->created_at->timezone(config('merchant-application.timezone'))->format('M j, Y'),
            ]);

            $application->update([
                'ghl_contact_id' => $contact['id'],
                // Once this application has created the contact it stays "ours", even after an update
                'ghl_contact_created' => $application->ghl_contact_created && $application->ghl_contact_id === $contact['id']
                    ? true
                    : $contact['created'],
            ]);

            if (!$application->ghl_document_id) {
                $application->update([
                    'ghl_document_id' => $this->ghl->sendAgreement($contact['id']),
                    'agreement_provider' => 'ghl',
                    'agreement_sent_at' => now(),
                ]);
            }

            $application->update(['ghl_error' => null]);
            $this->refreshSignature($application, force: true);
        } catch (GhlException $e) {
            $application->update(['ghl_error' => $e->getMessage()]);
        }

        return $application;
    }

    /**
     * PandaDoc: make the document from the template with Step 1 filled in. PandaDoc sends it
     * (with its own email to the owner) once it is ready, a few seconds later: Step 1 waits for
     * that, so Step 2 opens with the signing link. Failures are saved like GHL's.
     */
    private function preparePandaDocAgreement(Application $application): Application
    {
        try {
            if (!$application->ghl_document_id) {
                $application->update([
                    'ghl_document_id' => $this->pandadoc->createAgreement($application),
                    'agreement_provider' => 'pandadoc',
                    'ghl_sign_url' => null,
                    'agreement_sent_at' => now(),
                ]);
            }

            $application->update(['ghl_error' => null]);
            $this->refreshSignature($application, force: true);

            for ($i = 0; !$application->ghl_sign_url && !$application->isSigned() && $application->ghl_document_id && !$application->ghl_error
                && $i < config('merchant-application.pandadoc.wait_seconds'); $i++) {
                \Illuminate\Support\Sleep::for(1)->second();
                $this->refreshSignature($application, force: true);
            }
        } catch (GhlException $e) {
            $application->update(['ghl_error' => $e->getMessage()]);
        }

        return $application;
    }

    /**
     * Ask GHL whether the agreement is signed, and pick up the signing link.
     * Called by the page (polling, at most every 8 seconds) and by the GHL webhook.
     */
    public function refreshSignature(Application $application, bool $force = false): Application
    {
        if ($application->isSigned() || !$application->ghl_document_id) {
            return $application;
        }

        if (!$force && $application->agreement_checked_at?->gt(now()->subSeconds(8))) {
            return $application;
        }

        $application->update(['agreement_checked_at' => now()]);

        try {
            $state = $application->agreement_provider === 'pandadoc'
                ? $this->pandadoc->agreementStatus($application->ghl_document_id, $application->ghl_sign_url)
                : $this->ghl->agreementStatus($application->ghl_document_id, $application->agreement_sent_at ?? $application->created_at);
        } catch (GhlException $e) {
            Log::info('Agreement status check failed', ['application' => $application->id, 'error' => $e->getMessage()]);

            return $application;
        }

        // PandaDoc could not make the document: "Try again" makes a new one
        if ($state['failed'] ?? false) {
            $application->update(['ghl_document_id' => null, 'ghl_sign_url' => null, 'ghl_error' => 'PandaDoc could not create the document.']);

            return $application;
        }

        // PandaDoc refused to send it: shown on Step 2 with "Try again" (which tries the send again)
        if ($state['send_refused'] ?? false) {
            $application->update(['ghl_error' => 'PandaDoc refused to send the document.']);

            return $application;
        }

        if ($state['sign_url'] && $state['sign_url'] !== $application->ghl_sign_url) {
            $application->update(['ghl_sign_url' => $state['sign_url']]);
        }

        // PandaDoc: sent (or further) means an earlier error no longer applies
        if ($application->agreement_provider === 'pandadoc' && $application->ghl_error
            && in_array($state['status'], ['document.sent', 'document.viewed', 'document.completed'], true)) {
            $application->update(['ghl_error' => null]);
        }

        if ($state['signed']) {
            $application->update(['signed_at' => now(), 'status' => 'signed', 'ghl_error' => null]);

            // Signed: the deal goes to Pipedrive now, with or without documents
            \App\Jobs\MerchantApplication\PushApplicationToPipedrive::dispatchFor($application);
            // And the applicant gets the confirmation email with the PDF copy. A mail problem never
            // undoes the signature: it is logged, and the queue retries the email by itself
            // (switched off by config merchant-application.signed_email)
            try {
                if (config('merchant-application.signed_email')) {
                    \App\Jobs\MerchantApplication\SendSignedConfirmation::dispatch($application->id);
                } else {
                    // No signed email (it carries the link): the upload link goes by itself, right away
                    \App\Jobs\MerchantApplication\SendUploadLinkAfterSigning::dispatch($application->id);
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return $application;
    }

    /**
     * "Finish later": a unique link that expires, emailed to the owner. Only its hash is stored.
     * Returns the URL, or null when the email could not be sent.
     */
    public function sendUploadLink(Application $application): ?string
    {
        $this->assertSigned($application);

        $application->update([
            'documents_method' => 'later',
            'status' => $application->isComplete() ? 'complete' : 'documents_pending',
        ]);

        // The same link as in the "agreement signed" email, if it was sent
        $url = $this->uploadLinkFor($application);
        $days = (int) config('merchant-application.upload_link_days');

        // Text: resources/views/emails/merchant/application-upload-link.blade.php
        $sent = PortalMailer::send($application->owner_email, ...\App\Support\EmailTemplate::render('merchant.application-upload-link', [
            'firstName' => $application->owner_first_name,
            'businessName' => $application->business_name,
            'link' => $url,
            'days' => $days,
        ]));
        // [TODO] Also text the link once SMS is set up.

        if ($sent) {
            $application->update(['upload_link_sent_at' => now()]);
        }

        return $sent ? $url : null;
    }

    /**
     * The application's upload link, for the "agreement signed" email and "Finish later".
     * One link per application: an existing one is sent again, and each send gives it the
     * full number of days again. A new one is made only when there is none yet.
     */
    public function uploadLinkFor(Application $application): string
    {
        $token = $application->upload_token ? $application->upload_token_encrypted : null;

        // Only a token that still matches the stored hash is reused
        if (!$token || !hash_equals((string) $application->upload_token, hash('sha256', $token))) {
            $token = Str::random(40);
        }

        $application->update([
            'upload_token' => hash('sha256', $token),
            'upload_token_encrypted' => $token,
            'upload_token_expires_at' => now()->addDays((int) config('merchant-application.upload_link_days')),
        ]);

        return route('apply.link', $token);
    }

    public static function findByUploadToken(string $token): ?Application
    {
        $application = Application::where('upload_token', hash('sha256', $token))->first();

        return $application && $application->upload_token_expires_at?->isFuture() ? $application : null;
    }

    public function setNewLocation(Application $application, bool $newLocation): Application
    {
        $this->assertOpenForDocuments($application);
        $application->update(['new_location' => $newLocation]);

        return $application;
    }

    /** Record a file the browser has finished uploading to S3. */
    public function addFile(Application $application, string $field, string $key, string $name, string $uploadedBy = 'applicant'): ApplicationFile
    {
        $this->assertOpenForDocuments($application);

        $config = UploadFields::FIELDS[$field] ?? null;
        $name = basename($name);

        if (!$config || !isset(Application::DOCUMENTS[$field])) {
            throw ValidationException::withMessages(['field' => 'Unknown document section.']);
        }

        if (!str_starts_with($key, $this->storage->prefix($application)) || !in_array(UploadFields::extension($name), $config['ext'], true)) {
            throw ValidationException::withMessages(['file' => 'This file type is not accepted here.']);
        }

        $size = $this->storage->size($key);

        if ($size === null) {
            throw ValidationException::withMessages(['file' => "\"{$name}\" did not finish uploading. Please add it again."]);
        }

        return DB::transaction(function () use ($application, $field, $config, $key, $name, $size, $uploadedBy) {
            $existing = $application->files()->where('field', $field)->lockForUpdate()->get();

            if ($config['multi'] && $existing->count() >= $config['max']) {
                throw ValidationException::withMessages(['file' => "You can upload up to {$config['max']} files here."]);
            }

            if (!$config['multi']) {
                // Single-file sections keep the newest file, as on the existing form
                $existing->each(fn(ApplicationFile $f) => $this->removeFile($f));
            }

            return $application->files()->create([
                'field' => $field,
                's3_key' => $key,
                'original_name' => mb_substr($name, 0, 255),
                'size' => $size,
                'uploaded_by' => $uploadedBy,
            ]);
        });
    }

    public function removeFile(ApplicationFile $file): void
    {
        $this->assertOpenForDocuments($file->application);
        $this->storage->delete($file->s3_key);
        $file->delete();
    }

    /**
     * Send the documents on: create the lead exactly as the existing form does and start
     * the existing pipeline (PrepareUploadsJob → OCR → Pipedrive → emails).
     */
    public function submit(Application $application): Application
    {
        $this->assertOpenForDocuments($application);
        $application->load('files');

        if (!$application->hasRequiredDocuments()) {
            throw ValidationException::withMessages(['documents' => 'Upload every required document before you submit.']);
        }

        $lead = DB::transaction(function () use ($application) {
            $files = $application->files
                ->groupBy('field')
                ->map(fn($group) => $group->map(fn(ApplicationFile $f) => ['key' => $f->s3_key, 'name' => $f->original_name])->values()->all())
                ->all();

            $lead = Lead::create([
                'affiliate_id' => $application->affiliate_id,
                'deal_folder' => $application->owner_phone . '_' . Str::random(4),
                'owner_name' => $application->ownerName(),
                'business_name' => $application->business_name,
                'email' => $application->owner_email,
                'phone' => $application->owner_phone,
                'locations' => $application->locations,
                'new_location' => $application->new_location,
                'status' => 'processing',
                'stage' => 'upload',
                // The deal made when the agreement was signed: the pipeline adds the documents to it
                'pipedrive_person_id' => $application->pipedrive_deal_id ? $application->pipedrive_person_id : null,
                'pipedrive_org_id' => $application->pipedrive_deal_id ? $application->pipedrive_org_id : null,
                'pipedrive_deal_id' => $application->pipedrive_deal_id,
            ]);
            // The affiliate was told when the application came in: not again for this lead
            if ($application->affiliate_notified_at) {
                $lead->forceFill(['affiliate_notified_at' => $application->affiliate_notified_at])->save();
            }

            $lead->update(['payload' => ['intake' => ['files' => $files, 'result' => [
                'lead_id' => $lead->id,
                'email' => $application->owner_email,
                'phone' => $application->owner_phone,
                'owner_name' => $application->ownerName(),
                'business_name' => $application->business_name,
                'locations' => $application->locations,
                'new_location' => $application->new_location,
                'affiliate' => $application->affiliate?->name,
                'documents' => [],
                'statements' => [],
            ]]]]);

            $application->update([
                'lead_id' => $lead->id,
                'status' => 'complete',
                'documents_method' => $application->documents_method ?? 'now',
                'submitted_at' => now(),
                // The finish-later link is no longer needed
                'upload_token' => null,
                'upload_token_encrypted' => null,
                'upload_token_expires_at' => null,
            ]);

            return $lead;
        });

        PrepareUploadsJob::dispatch($lead->id);

        return $application;
    }

    private function assertEligible(array $input, array $place, ?string $ownContactId): void
    {
        $checks = [
            'business' => $this->eligibility->rating($place['rating']),
            'establishment_type' => $this->eligibility->type($input['establishment_type']),
        ];

        try {
            $checks['existing'] = $this->pipedrive->existingCheck($place);
        } catch (\Throwable $e) {
            Log::warning('Merchant application: Pipedrive address check failed', ['error' => $e->getMessage()]);
            $checks['existing'] = ['ok' => false, 'message' => "We couldn't finish our checks just now. Please try again in a minute."];
        }

        try {
            $checks['pipeline'] = $this->eligibility->pipeline(Str::lower($input['owner_email']), $input['owner_phone'], $ownContactId);
        } catch (\Throwable $e) {
            Log::warning('Merchant application: pipeline check failed', ['error' => $e->getMessage()]);
            $checks['pipeline'] = ['ok' => false, 'message' => "We couldn't finish our checks just now. Please try again in a minute."];
        }

        $failed = collect($checks)->reject(fn($c) => $c['ok'])->map(fn($c) => $c['message']);

        if ($failed->isNotEmpty()) {
            throw ValidationException::withMessages($failed->all());
        }
    }

    private function assertSigned(Application $application): void
    {
        if (!$application->isSigned()) {
            throw ValidationException::withMessages(['documents' => 'Sign the agreement first.']);
        }
    }

    private function assertOpenForDocuments(Application $application): void
    {
        $this->assertSigned($application);

        if ($application->isComplete()) {
            throw ValidationException::withMessages(['documents' => 'This application has already been submitted.']);
        }
    }
}
