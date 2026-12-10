<?php

namespace App\Services\MerchantApplication;

use App\Models\Lead;
use App\Models\MerchantApplication\Application;
use App\Services\AffiliatePortal\Pipedrive\DealPusher;
use App\Services\AffiliatePortal\Pipedrive\PipedriveClient;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * The merchant application and Pipedrive:
 *
 * 1. Step 1: the picked Google address is looked up among Pipedrive organizations. An
 *    organization at the same address with any deal (open, won or lost) blocks the applicant.
 * 2. Once the agreement is signed, the deal is created right away (Merchants → App Signed),
 *    with or without documents.
 * 3. Documents sent later go through the existing lead pipeline to that same deal; the OCR
 *    details (EIN, bank, DOB, home address) are written onto its organization and person.
 */
class PipedriveApplication
{
    /** Pages of 100 read per search term */
    private const SEARCH_PAGES = 5;

    public function __construct(private PipedriveClient $api, private DealPusher $pusher) {}

    public function configured(): bool
    {
        return $this->api->configured();
    }

    // ---------- 1. Already in Pipedrive ----------

    /**
     * ['ok' => bool, 'message' => string]. Throws when Pipedrive cannot be searched,
     * so the caller can fail closed.
     */
    public function existingCheck(array $place): array
    {
        $ok = ['ok' => true, 'message' => 'Not already in our system.'];

        // Google's long and short street forms ("2799 New York 112" / "2799 NY-112")
        $streets = collect([$place['street'] ?? '', $place['street_short'] ?? ''])
            ->filter()->map(fn($line) => $this->street((string) $line))
            ->filter(fn($s) => $s['number'] && $s['name'])->unique('name')->values()->all();

        $name = $this->businessName((string) ($place['name'] ?? ''));

        if (!$this->configured() || (!$streets && $name === '')) {
            return $ok;
        }

        // Already in Pipedrive: a deal at this address, or at an organization with this business name
        $key = 'apply-pipedrive-existing:' . md5(json_encode([$streets, $name, $place['postal_code'] ?? null, $place['city'] ?? null]));
        $exists = Cache::remember($key, now()->addMinutes(5), fn() => ($streets && $this->addressHasDeal($streets, $place))
            || ($name !== '' && $this->nameHasDeal($name, $place)) ? 1 : 0);

        return $exists ? ['ok' => false, 'message' => config('merchant-application.pipedrive.existing_message')] : $ok;
    }

    /**
     * An organization with the same business name that has a deal. When the organization has an
     * address it must be in the same ZIP (or city), so a business of the same name elsewhere
     * does not block.
     */
    private function nameHasDeal(string $name, array $place): bool
    {
        [$data] = $this->api->page('/organizations/search', ['term' => $name, 'fields' => 'name', 'limit' => 50]);

        foreach ($data['items'] ?? [] as $item) {
            $org = $item['item'] ?? [];

            if (!isset($org['id']) || $this->businessName((string) ($org['name'] ?? '')) !== $name
                || !$this->samePlace((string) ($org['address'] ?? ''), $place)) {
                continue;
            }

            if (!empty($this->api->get("/organizations/{$org['id']}/deals", ['status' => 'all_not_deleted', 'limit' => 1]))) {
                return true;
            }
        }

        return false;
    }

    /** "The Bella Notte, LLC" → "bella notte": case, punctuation, "the" and company endings ignored. */
    private function businessName(string $name): string
    {
        $words = preg_split('/\s+/', trim(preg_replace('/[^a-z0-9\s]/', ' ', Str::lower(str_replace('&', ' and ', $name))))) ?: [];
        $words = array_values(array_filter($words, fn($w) => $w !== ''));

        if (($words[0] ?? null) === 'the') {
            array_shift($words);
        }
        while ($words && in_array(end($words), ['llc', 'inc', 'corp', 'co', 'ltd', 'llp'], true)) {
            array_pop($words);
        }

        return implode(' ', $words);
    }

    /** An address with no ZIP or city to compare is taken as the same place. */
    private function samePlace(string $address, array $place): bool
    {
        if (trim($address) === '') {
            return true;
        }

        $zip = substr((string) ($place['postal_code'] ?? ''), 0, 5);
        if ($zip !== '' && preg_match('/\b(\d{5})(?:-\d{4})?\b/', $address, $m)) {
            return $m[1] === $zip;
        }

        $city = Str::lower(trim((string) ($place['city'] ?? '')));

        return $city === '' || Str::contains(Str::lower($address), $city);
    }

    /**
     * True when a Pipedrive person with this email or phone has a deal (open, won or lost):
     * the owner is already in the pipeline. Throws when Pipedrive cannot be searched.
     */
    public function ownerHasDeal(string $email, string $phone): bool
    {
        if (!$this->configured()) {
            return false;
        }

        $digits = substr(preg_replace('/\D/', '', $phone), -10);
        $searches = [['term' => $email, 'fields' => 'email', 'exact_match' => true]];
        if (strlen($digits) === 10) {
            // Deals pushed from here store the phone as +1XXXXXXXXXX; others may hold just the digits
            $searches[] = ['term' => '+1' . $digits, 'fields' => 'phone'];
            $searches[] = ['term' => $digits, 'fields' => 'phone'];
        }

        $people = [];
        foreach ($searches as $query) {
            [$data] = $this->api->page('/persons/search', $query + ['limit' => 50]);

            foreach ($data['items'] ?? [] as $item) {
                $person = $item['item'] ?? [];
                $emails = array_map('strtolower', (array) ($person['emails'] ?? []));
                $phones = array_map(fn($p) => substr(preg_replace('/\D/', '', (string) $p), -10), (array) ($person['phones'] ?? []));

                // Only a real match: the same email, or the same 10 phone digits
                if (isset($person['id']) && (in_array(strtolower($email), $emails, true) || ($digits && in_array($digits, $phones, true)))) {
                    $people[$person['id']] = true;
                }
            }
        }

        foreach (array_keys($people) as $personId) {
            if (!empty($this->api->get("/persons/{$personId}/deals", ['status' => 'all_not_deleted', 'limit' => 1]))) {
                return true;
            }
        }

        return false;
    }

    private function addressHasDeal(array $streets, array $place): bool
    {
        foreach ($this->organizationsNear($streets) as $org) {
            if (!$this->sameAddress((string) ($org['address'] ?? ''), $streets, $place)) {
                continue;
            }

            $deals = $this->api->get("/organizations/{$org['id']}/deals", ['status' => 'all_not_deleted', 'limit' => 1]);

            if (!empty($deals)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Organizations whose address may be this one. Pipedrive's word search misses some
     * streets ("2799 New York 112"), so the street number alone is searched too.
     */
    private function organizationsNear(array $streets): array
    {
        // Pipedrive finds "99-04" but not "9904", so the number is searched as written
        $terms = collect($streets)->flatMap(fn($street) => [
            strlen($street['raw_number']) >= 2 ? $street['raw_number'] : null,
            trim($street['raw_number'] . ' ' . $street['search_word']),
        ])->filter()->unique()->values()->all();
        $orgs = [];

        foreach ($terms as $term) {
            $start = 0;
            for ($pages = 0; $pages < self::SEARCH_PAGES; $pages++) {
                [$data, $pagination] = $this->api->page('/organizations/search', ['term' => $term, 'fields' => 'address', 'limit' => 100, 'start' => $start]);

                foreach ($data['items'] ?? [] as $item) {
                    if (isset($item['item']['id'])) {
                        $orgs[$item['item']['id']] = $item['item'];
                    }
                }

                if (empty($pagination['more_items_in_collection'])) {
                    break;
                }
                $start = $pagination['next_start'] ?? $start + 100;
            }
        }

        return array_values($orgs);
    }

    /**
     * Same street number and street name (a unit left on either side is ignored), and
     * the same ZIP, or the same city when the Pipedrive address has no ZIP.
     */
    private function sameAddress(string $address, array $streets, array $place): bool
    {
        $line = $this->street(Str::before($address, ','));

        $street = collect($streets)->first(fn($s) => $s['number'] === $line['number'] && $this->sameName($s['name'], $line['name']));
        if (!$street) {
            return false;
        }

        $zip = (string) ($place['postal_code'] ?? '');
        if ($zip !== '' && preg_match('/\b(\d{5})(?:-\d{4})?\b/', Str::after($address, ','), $m)) {
            return $m[1] === substr($zip, 0, 5);
        }

        $city = Str::lower(trim((string) ($place['city'] ?? '')));

        return $city === '' || Str::contains(Str::lower($address), $city);
    }

    /** "main st" and "main st 4" (a unit number or letter after the street) are the same street. */
    private function sameName(string $a, string $b): bool
    {
        if ($a === $b) {
            return true;
        }
        [$short, $long] = strlen($a) < strlen($b) ? [$a, $b] : [$b, $a];

        return $short !== '' && str_starts_with($long, $short . ' ')
            && preg_match('/^(\d+[a-z]?|[a-z])$/', trim(substr($long, strlen($short))));
    }

    /** "123 W. Main Street Suite 4" → number 123, name "w main st". */
    private function street(string $line): array
    {
        $words = preg_split('/\s+/', trim(preg_replace('/[^a-z0-9\s-]/', ' ', Str::lower($line)))) ?: [];
        $words = array_values(array_filter($words, fn($w) => $w !== ''));
        // Queens numbers are written "172-07" or "17207"
        $raw = isset($words[0]) && preg_match('/^\d+(?:-\d+)?[a-z]?$/', $words[0]) ? array_shift($words) : '';
        $number = str_replace('-', '', $raw);
        // The word searched in Pipedrive keeps its spelling ("South", not "s")
        $searchWord = collect($words)->first(fn($w) => strlen($w) >= 3) ?? ($words[0] ?? '');
        // "ny-112" → "ny 112"
        $words = array_values(array_filter(preg_split('/[\s-]+/', implode(' ', $words)) ?: [], fn($w) => $w !== ''));

        // Drop the unit ("suite 4", "unit b", "#5", "ste 200")
        foreach ($words as $i => $word) {
            if (in_array($word, ['suite', 'ste', 'unit', 'apt', 'fl', 'floor', 'rm', 'room'], true)) {
                $words = array_slice($words, 0, $i);
                break;
            }
        }

        $short = [
            'street' => 'st', 'avenue' => 'ave', 'av' => 'ave', 'road' => 'rd', 'boulevard' => 'blvd', 'drive' => 'dr',
            'lane' => 'ln', 'place' => 'pl', 'court' => 'ct', 'parkway' => 'pkwy', 'highway' => 'hwy', 'terrace' => 'ter',
            'square' => 'sq', 'circle' => 'cir', 'turnpike' => 'tpke', 'expressway' => 'expy', 'plaza' => 'plz',
            'north' => 'n', 'south' => 's', 'east' => 'e', 'west' => 'w',
            'first' => '1', 'second' => '2', 'third' => '3', 'fourth' => '4', 'fifth' => '5',
        ];
        $words = array_map(fn($w) => $short[$w] ?? preg_replace('/^(\d+)(st|nd|rd|th)$/', '$1', $w), $words);

        return ['number' => $number, 'raw_number' => $raw, 'name' => implode(' ', $words), 'search_word' => $searchWord];
    }

    // ---------- 2. The deal, once signed ----------

    /** Create the person, organization and deal (once). Saves any failure on the application. */
    public function push(Application $application): void
    {
        Cache::lock("merchant-application:pipedrive:{$application->id}", 300)->block(30, function () use ($application) {
            $application->refresh();

            if ($application->pipedrive_deal_id || !$application->isSigned()) {
                return;
            }

            // Documents already went through the lead pipeline, which made the deal
            if ($leadDeal = Lead::whereKey($application->lead_id)->value('pipedrive_deal_id')) {
                $application->forceFill(['pipedrive_deal_id' => $leadDeal, 'pipedrive_error' => null])->save();

                return;
            }

            try {
                $this->createDeal($application);
                $application->forceFill(['pipedrive_synced_at' => now(), 'pipedrive_error' => null])->save();
            } catch (\Throwable $e) {
                $application->forceFill(['pipedrive_error' => Str::limit($e->getMessage(), 490)])->save();
                throw $e;
            }
        });
    }

    private function createDeal(Application $application): void
    {
        $owner = config('services.pipedrive.owner_id');

        $personId = $application->pipedrive_person_id ?: $this->pusher->findOrCreatePerson($application->owner_email, [
            'name' => Str::title($application->ownerName()),
            'email' => $application->owner_email,
            'phone' => $application->owner_phone ? '+1' . $application->owner_phone : null,
        ]);
        $application->forceFill(['pipedrive_person_id' => $personId])->save();

        if (!$orgId = $application->pipedrive_org_id) {
            $orgId = (int) $this->api->post('/organizations', array_filter([
                'name' => $application->business_name,
                'address' => $application->address,
                'owner_id' => $owner ? (int) $owner : null,
                'visible_to' => 3,
            ]))['id'];
            $application->forceFill(['pipedrive_org_id' => $orgId])->save();
        }

        $payload = [
            'title' => $application->business_name,
            'person_id' => $personId,
            'org_id' => $orgId,
            'pipeline_id' => config('affiliate-portal-pipedrive.pipeline_id'),
            'stage_id' => config('merchant-application.pipedrive.stage_id'),
            'status' => 'open',
            'visible_to' => 3,
            'currency' => 'USD',
        ];

        if ($owner) {
            $payload['user_id'] = (int) $owner;
        }

        if ($application->affiliate) {
            $payload += $this->pusher->affiliateFields($application->affiliate);
        }

        $dealId = (int) $this->api->post('/deals', $payload)['id'];
        $application->forceFill(['pipedrive_deal_id' => $dealId])->save();

        $this->api->post('/notes', ['deal_id' => $dealId, 'content' => $this->note($application)]);
    }

    private function note(Application $application): string
    {
        $lines = array_filter([
            'Merchant application, agreement signed ' . $application->signed_at?->timezone(config('merchant-application.timezone'))->format('M j, Y g:i A T') . '.',
            'Business: ' . $application->business_name,
            'Address: ' . $application->address,
            'Establishment type: ' . $application->establishment_type,
            'Locations: ' . $application->locations,
            $application->google_rating !== null ? 'Google rating: ' . number_format((float) $application->google_rating, 1) : null,
            'Owner: ' . $application->ownerName() . ' · ' . $application->owner_email . ' · ' . $application->owner_phone,
            $application->affiliate ? 'Affiliate: ' . $application->affiliate->name : null,
            $application->ghl_document_id ? 'GHL agreement: ' . $application->ghl_document_id : null,
            'Documents: not sent yet. They will be added to this deal when they arrive.',
        ]);

        return implode('<br>', array_map('e', $lines));
    }

    // ---------- 3. Documents arrive later ----------

    /**
     * Called by the lead pipeline when the deal already exists: write the OCR details the
     * pipeline would have put on a new organization and person. Never throws.
     */
    public function enrich(?int $personId, ?int $orgId, array $data): void
    {
        $real = fn($value) => is_string($value) ? (trim($value) !== '' && trim($value) !== '.' ? trim($value) : null) : $value;

        try {
            $org = array_filter([
                // Same custom fields PipedriveService::createOrganization fills
                'a5caf4d8d131d8b6d965dc17a52d08de2d433bd9' => $real(str_replace('-', '', (string) ($data['identification_number'] ?? ''))),
                '87e4f8286776a95af868610d3c73af929b7da72f' => $real(Str::title((string) ($data['bank_name'] ?? ''))),
                'd48c4347fce9119821fe599ca67daec5b2be614f' => $real($data['routing_number'] ?? null),
                '7a749d6ff1cf7de4ecaa2ad3ffc8b35e1f1442a7' => $real($data['account_number'] ?? null),
            ]);
            if ($orgId && $org) {
                $this->api->put("/organizations/{$orgId}", $org);
            }

            $person = array_filter([
                // Same custom fields PipedriveService::createPerson fills: DOB and home address
                'c1370eac8a04feabd3a533ed981bf9a1a498b4a6' => $real($data['date_of_birth'] ?? null),
                '1367ab6ef1d586538eea139bc7e4971e204068c4' => $real(Str::title((string) ($data['home_address'] ?? ''))),
            ]);
            if ($personId && $person) {
                $this->api->put("/persons/{$personId}", $person);
            }
        } catch (\Throwable $e) {
            Log::warning('Merchant application: adding document details to Pipedrive failed', ['error' => $e->getMessage()]);
        }
    }
}
