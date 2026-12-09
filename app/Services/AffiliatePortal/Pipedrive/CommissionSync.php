<?php

namespace App\Services\AffiliatePortal\Pipedrive;

use App\Models\Affiliate;
use App\Models\AffiliatePortal\Commission;
use App\Models\AffiliatePortal\Deal;
use App\Models\AffiliatePortal\PortalNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Won Pipedrive deals → the affiliate's commissions. The affiliate is the person in the deal's
 * "Affiliate" field, matched to a portal affiliate by email. Funding and Commission are read
 * from the deal's fields as they are; nothing is calculated. Read-only for affiliates.
 */
class CommissionSync
{
    public function __construct(private PipedriveClient $api) {}

    /** Scan every won deal. Returns how many commissions were written. */
    public function syncAll(): int
    {
        $start = 0;
        $written = 0;
        $seen = [];

        do {
            [$rows, $pagination] = $this->api->page('/deals', ['status' => 'won', 'start' => $start, 'limit' => 500]);

            foreach ($rows as $row) {
                $seen[] = (int) $row['id'];
                $written += $this->fromDeal($row) ? 1 : 0;
            }

            $start = $pagination['next_start'] ?? 0;
        } while (!empty($pagination['more_items_in_collection']));

        // A deal that is no longer won takes its unpaid commission with it
        Commission::whereNotNull('pipedrive_deal_id')->whereNotIn('pipedrive_deal_id', $seen ?: [0])->where('status', 'upcoming')->delete();

        return $written;
    }

    /** Write (or remove) the commission for one Pipedrive deal. Returns true when one is written. */
    public function fromDeal(array $data): bool
    {
        $pipedriveId = (int) ($data['id'] ?? 0);
        $existing = Commission::where('pipedrive_deal_id', $pipedriveId)->first();

        if (($data['status'] ?? null) !== 'won') {
            if ($existing && $existing->status === 'upcoming') {
                $existing->delete();
            }

            return false;
        }

        $portalDeal = Deal::withTrashed()->where('pipedrive_deal_id', $pipedriveId)->first();
        $affiliateId = $portalDeal?->affiliate_id ?: $this->affiliateIdFor($data);

        if (!$affiliateId) {
            return false;
        }

        $funding = $this->number($data, 'funding');
        $amount = $this->number($data, 'commission');
        $commission = $existing ?? new Commission();
        $isNew = !$commission->exists;

        $commission->forceFill([
            'affiliate_id' => $affiliateId,
            'portal_deal_id' => $portalDeal?->id,
            'pipedrive_deal_id' => $pipedriveId,
            'merchant_name' => Str::limit($data['org_id']['name'] ?? $data['org_name'] ?? $data['title'] ?? 'Deal ' . $pipedriveId, 250, ''),
            'business_type' => $portalDeal?->business_type ?? $commission->business_type,
            'funded_at' => Carbon::parse($data['won_time'] ?? $data['close_time'] ?? now())->toDateString(),
            'funded_amount' => $funding ?? 0,
            'amount' => $amount,
            // Commission ÷ funded amount, shown in the Rate column
            'rate' => $this->rate($amount, $funding),
            // A commission set on the deal in Pipedrive counts as paid (as the client decided)
            'status' => $amount !== null ? 'paid' : 'upcoming',
            'paid_at' => $amount !== null ? ($commission->paid_at ?? now()->toDateString()) : null,
        ])->save();

        if ($isNew || ($amount !== null && $commission->wasChanged('amount'))) {
            PortalNotification::create([
                'affiliate_id' => $affiliateId,
                'portal_deal_id' => $portalDeal?->id,
                'title' => $isNew ? "Commission added for {$commission->merchant_name}" : "Commission updated for {$commission->merchant_name}",
                'body' => 'Funded $' . number_format((float) $commission->funded_amount) . '.'
                    . ($amount !== null ? ' Your commission: $' . number_format($amount, 2) . '.' : ' The commission amount will show once DPS sets it.'),
            ]);
        }

        return true;
    }

    /** Commission as a percentage of the funded amount, e.g. 1,500 of 50,000 → 3.00. Null when either is missing. */
    private function rate(?float $amount, ?float $funding): ?float
    {
        if ($amount === null || !$funding || $funding <= 0) {
            return null;
        }

        $rate = round($amount / $funding * 100, 2);

        // The column holds up to 999.99
        return $rate <= 999.99 ? $rate : null;
    }

    /** The portal affiliate whose email matches the deal's "Affiliate" person. */
    public function affiliateIdFor(array $data): ?int
    {
        $key = $this->api->fieldKey(config('affiliate-portal-pipedrive.fields.affiliate'));
        $person = $key ? ($data[$key] ?? null) : null;

        $emails = collect(is_array($person) ? ($person['email'] ?? []) : [])
            ->map(fn($e) => Str::lower(trim(is_array($e) ? ($e['value'] ?? '') : (string) $e)))
            ->filter()->values()->all();

        return $emails ? Affiliate::whereIn(\DB::raw('LOWER(email)'), $emails)->value('id') : null;
    }

    private function number(array $data, string $field): ?float
    {
        $key = $this->api->fieldKey(config("affiliate-portal-pipedrive.fields.{$field}"));
        $value = $key ? ($data[$key] ?? null) : null;

        return is_numeric($value) ? (float) $value : null;
    }
}
