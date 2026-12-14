<?php

namespace App\Services\AffiliatePortal\Pipedrive;

use App\Models\Affiliate;
use App\Models\AffiliatePortal\Deal;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Portal deal → Pipedrive: the owner as a person, the business as an organization, the deal
 * in Merchants → Deal In with the affiliate in its "Affiliate" field, a note with the referral
 * details, and the documents once they are in. Safe to run again: everything already in
 * Pipedrive is found, not created twice.
 */
class DealPusher
{
    public function __construct(private PipedriveClient $api) {}

    public function push(Deal $deal): void
    {
        // Leads from the affiliate's link and deals brought in from Pipedrive already live there
        if ($deal->lead_id || $deal->source === DealImporter::SOURCE) {
            return;
        }

        // One push per deal at a time, so two jobs never both create the deal
        Cache::lock("affiliate-portal:pipedrive-push:{$deal->id}", 300)->block(30, function () use ($deal) {
            $deal->refresh();

            try {
                if (!$deal->pipedrive_deal_id) {
                    $this->createDeal($deal);
                }

                app(SignedDealMover::class)->move($deal);

                // Documents go across once the deal reaches Docs In
                if ($deal->stage !== 'referred') {
                    $this->attachDocuments($deal);
                }
                app(AgreementFiles::class)->attachForDeal($deal);

                $deal->forceFill(['pipedrive_synced_at' => now(), 'pipedrive_error' => null])->save();
            } catch (\Throwable $e) {
                $deal->forceFill(['pipedrive_error' => Str::limit($e->getMessage(), 490)])->save();
                throw $e;
            }
        });
    }

    private function createDeal(Deal $deal): void
    {
        $affiliate = $deal->affiliate;
        $personId = $deal->pipedrive_person_id ?: $this->findOrCreatePerson($deal->owner_email, [
            'name' => Str::title($deal->ownerName()),
            'email' => $deal->owner_email,
            'phone' => $deal->owner_phone ? '+1' . $deal->owner_phone : null,
        ]);
        $deal->forceFill(['pipedrive_person_id' => $personId])->save();

        $orgId = $deal->pipedrive_org_id ?: $this->findOrCreateOrganization($deal);
        $deal->forceFill(['pipedrive_org_id' => $orgId])->save();

        // Duplicate guard: an open deal with the same title on the same person is this deal
        $existing = collect($this->api->get("/persons/{$personId}/deals", ['status' => 'open', 'limit' => 100]) ?? [])
            ->first(fn($d) => Str::lower(trim($d['title'] ?? '')) === Str::lower(trim($deal->business_name)));

        $dealId = $existing['id'] ?? null;

        if (!$dealId) {
            $payload = [
                'title' => $deal->business_name,
                'person_id' => $personId,
                'org_id' => $orgId,
                'pipeline_id' => config('affiliate-portal-pipedrive.pipeline_id'),
                'stage_id' => config('affiliate-portal-pipedrive.stage_id'),
                'status' => 'open',
                'visible_to' => 3,
                'currency' => 'USD',
            ];

            if ($owner = config('services.pipedrive.owner_id')) {
                $payload['user_id'] = (int) $owner;
            }

            if ($affiliate) {
                $payload += $this->affiliateFields($affiliate);
            }

            $dealId = $this->api->post('/deals', $payload)['id'];
            $this->api->post('/notes', ['deal_id' => $dealId, 'content' => $this->note($deal)]);
        }

        $deal->forceFill(['pipedrive_deal_id' => $dealId])->save();
    }

    /** The deal fields that credit the affiliate: Affiliate person, channel and channel id. */
    public function affiliateFields(Affiliate $affiliate): array
    {
        $fields = ['channel_id' => $affiliate->link()];

        if ($key = $this->api->fieldKey(config('affiliate-portal-pipedrive.fields.affiliate'))) {
            $fields[$key] = $this->findOrCreatePerson($affiliate->email, [
                'name' => Str::title($affiliate->name),
                'email' => $affiliate->email,
                'phone' => $affiliate->phone,
            ]);
        }

        if ($option = $this->api->optionId('channel', $affiliate->source_channel ?: Affiliate::DEFAULT_SOURCE_CHANNEL)) {
            $fields['channel'] = $option;
        }

        return $fields;
    }

    /** The Pipedrive person with this email, or a new one. */
    public function findOrCreatePerson(?string $email, array $data): int
    {
        if (filled($email)) {
            $found = $this->api->get('/persons/search', ['term' => $email, 'fields' => 'email', 'exact_match' => 'true', 'limit' => 1]);

            if ($id = $found['items'][0]['item']['id'] ?? null) {
                return (int) $id;
            }
        }

        $payload = array_filter($data) + ['visible_to' => 3];

        if ($owner = config('services.pipedrive.owner_id')) {
            $payload['owner_id'] = (int) $owner;
        }

        return (int) $this->api->post('/persons', $payload)['id'];
    }

    private function findOrCreateOrganization(Deal $deal): int
    {
        $found = $this->api->get('/organizations/search', ['term' => $deal->business_name, 'fields' => 'name', 'exact_match' => 'true', 'limit' => 5]);
        $match = collect($found['items'] ?? [])->first(function ($item) use ($deal) {
            $address = Str::lower((string) ($item['item']['address'] ?? ''));

            return $address === '' || Str::contains($address, Str::lower(Str::before($deal->address, ',')));
        });

        if ($id = $match['item']['id'] ?? null) {
            return (int) $id;
        }

        $payload = ['name' => $deal->business_name, 'address' => $deal->address, 'visible_to' => 3];

        if ($owner = config('services.pipedrive.owner_id')) {
            $payload['owner_id'] = (int) $owner;
        }

        return (int) $this->api->post('/organizations', $payload)['id'];
    }

    private function attachDocuments(Deal $deal): void
    {
        foreach ($deal->documents()->whereNull('pipedrive_file_id')->get() as $document) {
            $contents = Storage::disk($document->disk)->get($document->path);

            if ($contents === null) {
                continue;
            }

            $name = Str::slug($document->label()) . '-' . $document->original_name;
            $fileId = $this->api->attachFile($deal->pipedrive_deal_id, $contents, $name);
            $document->forceFill(['pipedrive_file_id' => $fileId])->save();
        }
    }

    private function note(Deal $deal): string
    {
        $yes = fn($v) => $v ? 'Yes' : 'No';
        $lines = [
            '<b>Submitted from the Affiliate Portal</b>',
            'Affiliate: ' . e($deal->affiliate?->name ?? '—') . ($deal->affiliate?->email ? ' (' . e($deal->affiliate->email) . ')' : ''),
            'Business: ' . e($deal->business_name) . ' · ' . e($deal->business_type),
            'Address: ' . e($deal->address),
            'Locations: ' . $deal->locations . ($deal->new_location ? ' (new location)' : ''),
            'Google rating: ' . ($deal->google_rating ? number_format($deal->google_rating, 1) : 'not checked'),
            'Owner: ' . e($deal->ownerName()) . ' · ' . e($deal->owner_phone) . ' · ' . e($deal->owner_email),
            '$50K+ a month in card sales: ' . $yes($deal->card_sales_50k),
            'Open to switching processing & POS: ' . $yes($deal->open_to_switch),
        ];

        if (filled($deal->notes)) {
            $lines[] = 'Notes: ' . nl2br(e($deal->notes));
        }

        return implode('<br>', $lines);
    }
}
