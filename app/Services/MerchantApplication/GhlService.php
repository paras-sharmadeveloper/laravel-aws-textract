<?php

namespace App\Services\MerchantApplication;

use Carbon\CarbonInterface;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * GoHighLevel (LeadConnector API v2) calls for the merchant application:
 * the sales pipeline check, the contact, and the agreement in Documents & Contracts.
 *
 * Every method throws GhlException when GHL cannot be reached or refuses the call,
 * so the caller can show a clear message and let the applicant try again.
 *
 * [TODO] Verify each call against the live GHL account (request and response shapes
 * follow the public API docs; they have not been tested on the real account yet).
 */
class GhlService
{
    /** GHL rejects a documents page larger than 21 ("limit must not be greater than 21") */
    private const STATUS_PAGE_SIZE = 20;

    /** Pages read per status check: 200 documents sent in the window around this one */
    private const STATUS_PAGES = 10;

    public function configured(): bool
    {
        $c = config('merchant-application.ghl');

        return filled($c['api_key']) && filled($c['location_id']);
    }

    public function agreementConfigured(): bool
    {
        $c = config('merchant-application.ghl');

        return $this->configured() && filled($c['agreement_template_id']) && filled($c['user_id']);
    }

    /**
     * Contacts already in GHL with this email or phone, as [id => contact].
     */
    public function findContacts(string $email, string $phone): array
    {
        $found = [];

        foreach (['email' => $email, 'number' => '+1' . $phone] as $key => $value) {
            $response = $this->send(fn() => $this->client()->get('/contacts/search/duplicate', [
                'locationId' => $this->locationId(),
                $key => $value,
            ]), 'contact search');

            if ($id = $response->json('contact.id')) {
                $found[$id] = $response->json('contact');
            }
        }

        return $found;
    }

    /** True when the contact has at least one open opportunity in any pipeline. */
    public function hasOpenOpportunity(string $contactId): bool
    {
        $response = $this->send(fn() => $this->client()->get('/opportunities/search', [
            'location_id' => $this->locationId(),
            'contact_id' => $contactId,
            'status' => 'open',
            'limit' => 1,
        ]), 'opportunity search');

        return count($response->json('opportunities') ?? []) > 0;
    }

    /**
     * Create or update the owner's contact. Business details go on the contact so the
     * agreement template can fill them in with merge fields.
     *
     * @return array{id: string, created: bool}
     */
    public function upsertContact(array $contact): array
    {
        $response = $this->send(fn() => $this->client()->post('/contacts/upsert', array_filter([
            'locationId' => $this->locationId(),
            'firstName' => $contact['first_name'],
            'lastName' => $contact['last_name'],
            'email' => $contact['email'],
            'phone' => '+1' . $contact['phone'],
            'companyName' => $contact['business_name'] ?? null,
            'address1' => $contact['street'] ?? null,
            'city' => $contact['city'] ?? null,
            'state' => $contact['state'] ?? null,
            'postalCode' => $contact['postal_code'] ?? null,
            'country' => 'US',
            'source' => 'DPS merchant application',
            'tags' => [config('merchant-application.ghl.contact_tag')],
            'customFields' => $this->customFields($contact) ?: null,
        ], fn($v) => $v !== null && $v !== '')), 'contact upsert');

        $id = $response->json('contact.id');

        if (!$id) {
            throw new GhlException('GHL did not return a contact id.');
        }

        return ['id' => (string) $id, 'created' => (bool) $response->json('new')];
    }

    /**
     * Create the agreement from the template for this contact and send it to them.
     * Returns the GHL document id.
     */
    public function sendAgreement(string $contactId): string
    {
        $response = $this->send(fn() => $this->client()->post('/proposals/templates/send', [
            'templateId' => config('merchant-application.ghl.agreement_template_id'),
            'userId' => config('merchant-application.ghl.user_id'),
            'locationId' => $this->locationId(),
            'contactId' => $contactId,
            'sendDocument' => true,
        ]), 'agreement send');

        $documentId = collect($response->json('links') ?? [])->pluck('documentId')->filter()->first();

        if (!$documentId) {
            throw new GhlException('GHL did not return a document id.');
        }

        return (string) $documentId;
    }

    /**
     * The agreement's state: ['found', 'signed', 'status', 'sign_url'].
     * GHL has no single-document endpoint, so recent documents are listed and matched by id.
     */
    public function agreementStatus(string $documentId, CarbonInterface $sentAt): array
    {
        // GHL caps a page at 21 documents, so the sent window is read a page at a time
        $document = null;
        for ($skip = 0; $skip < self::STATUS_PAGES * self::STATUS_PAGE_SIZE && !$document; $skip += self::STATUS_PAGE_SIZE) {
            $response = $this->send(fn() => $this->client()->get('/proposals/document', [
                'locationId' => $this->locationId(),
                'dateFrom' => $sentAt->copy()->subDay()->toIso8601ZuluString(),
                'dateTo' => now()->addDay()->toIso8601ZuluString(),
                'limit' => self::STATUS_PAGE_SIZE,
                'skip' => $skip,
            ]), 'agreement status');

            $page = $response->json('documents') ?? [];
            $document = collect($page)->first(fn($d) => ($d['_id'] ?? $d['documentId'] ?? null) === $documentId);

            if (count($page) < self::STATUS_PAGE_SIZE) {
                break;
            }
        }

        if (!$document) {
            return ['found' => false, 'signed' => false, 'status' => null, 'sign_url' => null];
        }

        $status = (array) ($document['status'] ?? []);
        $signer = collect($document['recipients'] ?? [])->first(fn($r) => ($r['role'] ?? null) === 'signer')
            ?? ($document['recipients'][0] ?? []);

        return [
            'found' => true,
            'signed' => (bool) array_intersect($status, ['completed', 'accepted']) || !empty($signer['hasCompleted']),
            'status' => $status[0] ?? null,
            'sign_url' => $signer['shareLink'] ?? null,
        ];
    }

    /** The contact's custom field values, by GHL field id. Fields missing in GHL are left out. */
    private function customFields(array $contact): array
    {
        $ids = $this->customFieldIds();
        $values = [];

        foreach (config('merchant-application.ghl.contact_fields', []) as $name => $fieldKey) {
            $value = $contact[$name] ?? null;

            if (isset($ids[$fieldKey]) && $value !== null && $value !== '') {
                $values[] = ['id' => $ids[$fieldKey], 'field_value' => (string) $value];
            }
        }

        return $values;
    }

    /**
     * Contact custom field ids by field key, cached for an hour. Empty when GHL cannot list them:
     * the contact is still saved, only without these fields.
     */
    private function customFieldIds(): array
    {
        $key = 'merchant-application:ghl-custom-fields:' . $this->locationId();

        if (is_array($cached = Cache::get($key))) {
            return $cached;
        }

        try {
            $response = $this->send(fn() => $this->client()->get("/locations/{$this->locationId()}/customFields", ['model' => 'contact']), 'custom fields');
        } catch (GhlException) {
            return [];
        }

        $ids = collect($response->json('customFields') ?? [])->filter(fn($f) => filled($f['fieldKey'] ?? null) && filled($f['id'] ?? null))
            ->mapWithKeys(fn($f) => [$f['fieldKey'] => $f['id']])->all();
        Cache::put($key, $ids, now()->addHour());

        return $ids;
    }

    private function send(callable $call, string $what): Response
    {
        if (!$this->configured()) {
            throw new GhlException('GHL is not connected.');
        }

        try {
            $response = $call();
        } catch (\Throwable $e) {
            Log::warning("GHL {$what} failed", ['error' => $e->getMessage()]);

            throw new GhlException("GHL {$what} failed.", previous: $e);
        }

        if (!$response->successful()) {
            Log::warning("GHL {$what} failed", ['status' => $response->status(), 'body' => mb_substr($response->body(), 0, 1000)]);

            throw new GhlException("GHL {$what} failed ({$response->status()}).");
        }

        return $response;
    }

    private function client(): PendingRequest
    {
        return Http::baseUrl(config('merchant-application.ghl.base_url'))
            ->withToken(config('merchant-application.ghl.api_key'))
            ->withHeaders(['Version' => config('merchant-application.ghl.version'), 'Accept' => 'application/json'])
            ->timeout(12);
    }

    private function locationId(): string
    {
        return (string) config('merchant-application.ghl.location_id');
    }
}
