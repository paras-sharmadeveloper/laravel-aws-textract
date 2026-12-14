<?php

namespace App\Services\MerchantApplication;

use App\Models\MerchantApplication\Application;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * The Merchant Program Application and Agreement in PandaDoc: a document is made from the
 * template with Step 1 filled in, sent to the owner (role "Client"), and checked until signed.
 */
class PandaDocService
{
    public function configured(): bool
    {
        return filled(config('merchant-application.pandadoc.api_key'))
            && filled(config('merchant-application.pandadoc.template_id'));
    }

    /** Make the document from the template, filled from Step 1. Returns the document id. */
    public function createAgreement(Application $application): string
    {
        $response = $this->send(fn() => $this->client()->post('/documents', [
            'name' => "Merchant Program Application and Agreement - {$application->business_name}",
            'template_uuid' => config('merchant-application.pandadoc.template_id'),
            'recipients' => [[
                'email' => $application->owner_email,
                'first_name' => $application->owner_first_name,
                'last_name' => $application->owner_last_name,
                'role' => config('merchant-application.pandadoc.signer_role'),
            ], ...$this->affiliateCc($application)],
            'fields' => $this->onlyTemplateFields($this->fields($application)),
            // pipedrive.deal_id: the key PandaDoc's own Pipedrive integration puts on documents made from a deal
            'metadata' => ['application_id' => (string) $application->public_id]
                + ($application->pipedrive_deal_id ? ['pipedrive.deal_id' => (string) $application->pipedrive_deal_id] : []),
        ] + ($this->senderEmail() ? ['owner' => ['email' => $this->senderEmail()]] : [])), 'agreement create');

        $id = $response->json('id');

        if (!$id) {
            throw new PandaDocException('PandaDoc did not return a document id.');
        }

        return (string) $id;
    }

    /**
     * The agreement's state: ['found', 'signed', 'status', 'sign_url', 'failed'].
     * A new document is a draft after a few seconds; it is sent from here then (PandaDoc also
     * emails it to the owner), and the send answer carries the owner's signing link.
     */
    public function agreementStatus(string $documentId, ?string $signUrl = null): array
    {
        $response = $this->client()->get("/documents/{$documentId}");

        // Just made: PandaDoc answers 404 until the document is ready
        if ($response->status() === 404) {
            return $this->state(false, null, $signUrl);
        }

        $status = (string) $this->checked($response, 'agreement status')->json('status');

        // Sent: signed for us as soon as the owner (signer role) has signed, without waiting for
        // the internal signers, whose part can take longer
        if (!in_array($status, ['document.draft', 'document.completed', 'document.error', 'document.uploaded'], true)) {
            $details = $this->send(fn() => $this->client()->get("/documents/{$documentId}/details"), 'agreement details');
            $owner = $this->signer($details->json('recipients') ?? []);

            return $this->state(true, $status, $signUrl ?: ($owner['shared_link'] ?? null), !empty($owner['has_completed']));
        }

        // Already sent by us (we have its link): PandaDoc can still say "draft" for a few seconds
        // after sending, and a second send would be refused, so it is not sent again
        if ($status === 'document.draft' && $signUrl) {
            return $this->state(true, 'document.sent', $signUrl);
        }

        if ($status === 'document.draft') {
            $sent = $this->client()->post("/documents/{$documentId}/send", $this->sendOptions());

            // 409: no longer a draft, so it was sent already (by another check at the same moment)
            if ($sent->status() === 409) {
                return $this->agreementStatusAfterSend($documentId);
            }

            // Refused (not a busy or broken PandaDoc): the owner never gets it, so Step 2 shows the error.
            // With a sandbox key PandaDoc only sends to the sender's own email domain.
            if ($sent->clientError() && $sent->status() !== 429) {
                Log::warning('PandaDoc agreement send refused', ['document' => $documentId, 'status' => $sent->status(), 'body' => mb_substr($sent->body(), 0, 1000)]);

                return $this->state(true, $status, $signUrl) + ['send_refused' => true];
            }

            $this->checked($sent, 'agreement send');
            $status = (string) ($sent->json('status') ?: 'document.sent');
            $signUrl = $this->signerLink($sent->json('recipients') ?? []) ?? $signUrl;
        }

        return $this->state(true, $status, $signUrl);
    }

    /**
     * Sent by PandaDoc's email too (not silent). With PANDADOC_SENDER_EMAIL set, that workspace
     * member is the sender instead of the API key's owner.
     */
    private function sendOptions(): array
    {
        $options = ['silent' => false];

        if ($sender = $this->senderEmail()) {
            $options['sender'] = ['email' => $sender];
        }

        return $options;
    }

    /** PANDADOC_SENDER_EMAIL: the workspace member who owns and sends the document, or null for the key's owner. */
    private function senderEmail(): ?string
    {
        return trim((string) config('merchant-application.pandadoc.sender_email')) ?: null;
    }

    /**
     * The affiliate whose link the application came through, in CC (a recipient without a role
     * is a CC in PandaDoc: they get the document, they do not sign). Not when it is the owner.
     */
    private function affiliateCc(Application $application): array
    {
        $affiliate = $application->affiliate;
        $email = trim((string) $affiliate?->email);

        if ($email === '' || strcasecmp($email, (string) $application->owner_email) === 0) {
            return [];
        }

        $name = trim((string) $affiliate->name);

        return [[
            'email' => $email,
            'first_name' => (string) strtok($name, ' '),
            'last_name' => trim((string) substr($name, strlen((string) strtok($name, ' ')))),
        ]];
    }

    /** The state of a document that was sent, with the owner's link from its details. */
    private function agreementStatusAfterSend(string $documentId): array
    {
        $details = $this->send(fn() => $this->client()->get("/documents/{$documentId}/details"), 'agreement details');
        $status = (string) ($details->json('status') ?: 'document.sent');

        // Still shown as a draft for a moment after sending: it is sent
        return $this->state(true, $status === 'document.draft' ? 'document.sent' : $status, $this->signerLink($details->json('recipients') ?? []));
    }

    /**
     * The agreement as PandaDoc keeps it (PDF bytes), with the owner's signature: it can be
     * downloaded before the internal signers finish. A failure is thrown and the caller
     * (a queued job) tries again later.
     */
    public function download(string $documentId): string
    {
        $response = $this->send(fn() => $this->client()->timeout(60)->get("/documents/{$documentId}/download"), 'agreement download');
        $pdf = $response->body();

        if (!str_starts_with($pdf, '%PDF')) {
            throw new PandaDocException('PandaDoc did not return a PDF.');
        }

        return $pdf;
    }

    /**
     * The template's fields filled from Step 1, by PandaDoc field name. Only what the
     * application holds is sent; the rest stays empty in the document.
     */
    public function fields(Application $application): array
    {
        [$house, $street] = $this->splitStreet((string) $application->street);

        $values = [
            'Person.FirstName' => $application->owner_first_name,
            'Person.LastName' => $application->owner_last_name,
            'Person.Name' => trim("{$application->owner_first_name} {$application->owner_last_name}"),
            'Person.Email' => $application->owner_email,
            // The owner's cell from Step 1. Person.Phone is the owner's own phone field (also what
            // documents made from Pipedrive fill with the person's phone); the template's Cell Phone
            // box is Organization.Business_Phone today, which gets the same cell from here.
            'Person.Phone' => $application->owner_phone ? \App\Support\Phone::display($application->owner_phone) : null,
            'Organization.DBA' => $application->business_name,
            'Organization.Business_Phone' => $application->owner_phone ? \App\Support\Phone::display($application->owner_phone) : null,
            'Organization.Address.House' => $house,
            'Organization.Address.Street' => $street,
            // Applications saved before the city fallback: the city as written in the address
            'Organization.Address.City' => $application->city ?: BusinessSearchService::cityFromAddress((string) $application->address),
            'Organization.Address.State' => $application->state,
            'Organization.Address.ZIP' => $application->postal_code,
            'Deal.Affiliate.Name' => $application->affiliate?->name ?? 'DPS Payments',
        ];

        // Amount requested: the template field named in config (PANDADOC_AMOUNT_FIELD)
        if ($field = config('merchant-application.pandadoc.amount_field')) {
            $values[$field] = $application->amount_requested ? '$' . number_format($application->amount_requested) : null;
        }

        return collect($values)
            ->filter(fn($value) => $value !== null && $value !== '')
            ->map(fn($value) => ['value' => (string) $value])
            ->all();
    }

    /**
     * Only the fields the template has (a field missing from the template, e.g. before the amount
     * field is named there, is left out instead of risking the document). The template's field
     * names are kept 10 minutes; if they cannot be read, everything is sent.
     */
    private function onlyTemplateFields(array $fields): array
    {
        $template = (string) config('merchant-application.pandadoc.template_id');

        $names = Cache::remember("pandadoc-template-fields:{$template}", now()->addMinutes(10), function () use ($template) {
            try {
                $response = $this->client()->get("/templates/{$template}/details");
            } catch (\Throwable) {
                return null;
            }

            $names = $response->successful()
                ? collect($response->json('fields') ?? [])->flatMap(fn($f) => [$f['merge_field'] ?? null, $f['name'] ?? null])->filter()->unique()->values()->all()
                : [];

            // Nothing read: not kept, and everything is sent
            return $names ?: null;
        });

        return $names === null ? $fields : array_intersect_key($fields, array_flip($names));
    }

    /** "12 Court Street" → ['12', 'Court Street']; without a number the whole street is the street. */
    private function splitStreet(string $street): array
    {
        return preg_match('/^(\d[\w\-\/]*)\s+(.+)$/u', trim($street), $m)
            ? [$m[1], $m[2]]
            : [null, trim($street) ?: null];
    }

    private function signerLink(array $recipients): ?string
    {
        return $this->signer($recipients)['shared_link'] ?? null;
    }

    /** The owner among the recipients: the signer role ("Client"). The template has internal signers too. */
    private function signer(array $recipients): array
    {
        $role = config('merchant-application.pandadoc.signer_role');

        return collect($recipients)->first(fn($r) => ($r['role'] ?? null) === $role)
            ?? (count($recipients) === 1 ? $recipients[0] : []);
    }

    private function state(bool $found, ?string $status, ?string $signUrl, bool $ownerSigned = false): array
    {
        return [
            'found' => $found,
            'signed' => $status === 'document.completed' || $ownerSigned,
            'status' => $status,
            'sign_url' => $signUrl,
            // The document could not be made: a new one is needed
            'failed' => $status === 'document.error',
        ];
    }

    private function send(callable $call, string $what): Response
    {
        if (!$this->configured()) {
            throw new PandaDocException('PandaDoc is not connected.');
        }

        try {
            $response = $call();
        } catch (\Throwable $e) {
            Log::warning("PandaDoc {$what} failed", ['error' => $e->getMessage()]);

            throw new PandaDocException("PandaDoc {$what} failed.", previous: $e);
        }

        return $this->checked($response, $what);
    }

    private function checked(Response $response, string $what): Response
    {
        if (!$response->successful()) {
            Log::warning("PandaDoc {$what} failed", ['status' => $response->status(), 'body' => mb_substr($response->body(), 0, 1000)]);

            throw new PandaDocException("PandaDoc {$what} failed ({$response->status()}).");
        }

        return $response;
    }

    private function client(): PendingRequest
    {
        if (!$this->configured()) {
            throw new PandaDocException('PandaDoc is not connected.');
        }

        return Http::baseUrl(config('merchant-application.pandadoc.base_url'))
            ->withHeaders(['Authorization' => 'API-Key ' . config('merchant-application.pandadoc.api_key'), 'Accept' => 'application/json'])
            ->timeout(15);
    }
}
