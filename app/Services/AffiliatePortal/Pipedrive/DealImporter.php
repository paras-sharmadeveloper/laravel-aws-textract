<?php

namespace App\Services\AffiliatePortal\Pipedrive;

use App\Models\AffiliatePortal\Deal;
use Carbon\Carbon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Pipedrive → portal: a Merchants deal whose "Affiliate" person matches a portal affiliate
 * by email becomes a card on that affiliate's My deals board.
 *
 * Open, won and lost deals are brought in; lost ones go to the Lost column (as the client chose).
 * The deal already lives in Pipedrive, so the card is never pushed back.
 */
class DealImporter
{
    public const SOURCE = 'pipedrive';

    /** Pipedrive deal statuses that have a card on the board */
    public const STATUSES = ['open', 'won', 'lost'];

    public function __construct(private CommissionSync $commissions) {}

    /** True when this Pipedrive deal belongs on a portal board. */
    public function inScope(array $data): bool
    {
        return in_array($data['status'] ?? null, self::STATUSES, true)
            && (int) ($data['pipeline_id'] ?? 0) === (int) config('affiliate-portal-pipedrive.pipeline_id');
    }

    /** Create the card. Null when the deal is out of scope or no affiliate matches. */
    public function create(array $data, string $stage): ?Deal
    {
        $pipedriveId = (int) ($data['id'] ?? 0);
        $affiliateId = $this->commissions->affiliateIdFor($data);

        if (!$pipedriveId || !$affiliateId || !$this->inScope($data)) {
            return null;
        }

        $person = is_array($data['person_id'] ?? null) ? $data['person_id'] : [];
        [$first, $last] = $this->splitName((string) ($person['name'] ?? $data['person_name'] ?? ''));
        $addedAt = $this->time($data['add_time'] ?? null) ?? now();
        $movedAt = $this->time($data['won_time'] ?? $data['lost_time'] ?? null) ?? $this->time($data['stage_change_time'] ?? null) ?? $addedAt;

        try {
            return DB::transaction(function () use ($data, $pipedriveId, $affiliateId, $person, $first, $last, $addedAt, $movedAt, $stage) {
                $deal = new Deal();
                $deal->forceFill([
                    'affiliate_id' => $affiliateId,
                    'source' => self::SOURCE,
                    'business_name' => self::businessName($data) ?: "Deal {$pipedriveId}",
                    'address' => (string) ($data['org_id']['address'] ?? ''),
                    'business_type' => '',
                    'locations' => 1,
                    'owner_first_name' => $first,
                    'owner_last_name' => $last,
                    'owner_email' => $this->primary($person['email'] ?? []),
                    'owner_phone' => preg_replace('/\D/', '', $this->primary($person['phone'] ?? [])),
                    'stage' => $stage,
                    'stage_changed_at' => $movedAt,
                    'waiting_on_affiliate' => false,
                    'pipedrive_deal_id' => $pipedriveId,
                    'pipedrive_person_id' => $person['value'] ?? null,
                    'pipedrive_org_id' => $data['org_id']['value'] ?? null,
                    'pipedrive_synced_at' => now(),
                    'created_at' => $addedAt,
                    'updated_at' => now(),
                ]);
                $deal->timestamps = false;
                $deal->save();

                $deal->events()->create(['stage' => 'referred', 'occurred_at' => $addedAt]);
                if ($stage !== 'referred') {
                    $deal->events()->create(['stage' => $stage, 'occurred_at' => $movedAt]);
                }

                return $deal;
            });
        } catch (UniqueConstraintViolationException) {
            // Another sync made it first
            return Deal::withTrashed()->where('pipedrive_deal_id', $pipedriveId)->first();
        }
    }

    /**
     * Bring an existing card up to date with the Pipedrive deal: business name, address, owner,
     * the linked person and organization, and the affiliate when the "Affiliate" field now points
     * to another portal affiliate. Values Pipedrive leaves empty never wipe what the card has.
     */
    public function refresh(Deal $deal, array $data): void
    {
        $person = is_array($data['person_id'] ?? null) ? $data['person_id'] : [];
        $org = is_array($data['org_id'] ?? null) ? $data['org_id'] : [];
        [$first, $last] = $this->splitName((string) ($person['name'] ?? $data['person_name'] ?? ''));

        $fields = array_filter([
            'business_name' => self::businessName($data),
            'address' => (string) ($org['address'] ?? ''),
            'owner_first_name' => $first,
            'owner_last_name' => $last,
            'owner_email' => $this->primary($person['email'] ?? []),
            'owner_phone' => preg_replace('/\D/', '', $this->primary($person['phone'] ?? [])),
            'pipedrive_person_id' => $person['value'] ?? null,
            'pipedrive_org_id' => $org['value'] ?? null,
            'affiliate_id' => $this->commissions->affiliateIdFor($data),
        ], fn($value) => filled($value));

        $deal->forceFill($fields);

        if ($deal->isDirty()) {
            $deal->forceFill(['pipedrive_synced_at' => now()])->save();
        }
    }

    /**
     * The business as the portal shows it: its DBA. In Pipedrive the deal title is the DBA
     * ("Original Pete's Pizza & Wings") and the organization is the legal name ("GGeras LLC"),
     * so the title comes first and the organization only stands in when there is no title.
     */
    public static function businessName(array $data): string
    {
        $org = is_array($data['org_id'] ?? null) ? $data['org_id'] : [];
        $name = trim((string) ($data['title'] ?? '')) ?: trim((string) ($org['name'] ?? $data['org_name'] ?? ''));

        return Str::limit($name, 250, '');
    }

    private function primary($values): string
    {
        $list = collect(is_array($values) ? $values : [])->filter(fn($v) => is_array($v) && filled($v['value'] ?? null));

        return (string) (($list->firstWhere('primary', true) ?? $list->first())['value'] ?? '');
    }

    private function splitName(string $name): array
    {
        $parts = preg_split('/\s+/', trim($name), 2) ?: [];

        return [$parts[0] ?? '', $parts[1] ?? ''];
    }

    private function time($value): ?Carbon
    {
        return $value ? Carbon::parse($value, 'UTC') : null;
    }
}
