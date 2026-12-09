<?php

namespace App\Services\AffiliatePortal\Pipedrive;

use App\Models\Affiliate;
use App\Models\AffiliatePortal\Deal;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Read-only: for each Merchants deal in Pipedrive (open and/or won), is it on an affiliate's
 * board, and if not, why. Used by Admin → Pipedrive sync and portal:pipedrive-check.
 */
class Coverage
{
    public const OK = 'On the board';

    public function __construct(private PipedriveClient $api) {}

    /**
     * @return array{checked: int, summary: array<string, int>, unmatched: array<string, int>, missing: array<int, array>}
     */
    public function report(array $statuses = ['open', 'won']): array
    {
        $key = $this->api->fieldKey(config('affiliate-portal-pipedrive.fields.affiliate'));
        if (!$key) {
            throw new RuntimeException('The "' . config('affiliate-portal-pipedrive.fields.affiliate') . '" deal field was not found in Pipedrive.');
        }

        $deals = collect();
        foreach ($statuses as $status) {
            $start = 0;
            do {
                [$rows, $pagination] = $this->api->page('/deals', ['status' => $status, 'start' => $start, 'limit' => 500]);
                $deals = $deals->merge($rows);
                $start = $pagination['next_start'] ?? 0;
            } while (!empty($pagination['more_items_in_collection']));
        }
        $deals = $deals->where('pipeline_id', (int) config('affiliate-portal-pipedrive.pipeline_id'))->values();

        $affiliates = Affiliate::all()->keyBy(fn($a) => Str::lower(trim((string) $a->email)));
        $cards = Deal::withTrashed()->whereIn('pipedrive_deal_id', $deals->pluck('id')->all() ?: [0])->get()->keyBy('pipedrive_deal_id');

        $rows = $deals->map(function ($d) use ($key, $affiliates, $cards) {
            $person = is_array($d[$key] ?? null) ? $d[$key] : null;
            $emails = collect($person['email'] ?? [])->map(fn($e) => Str::lower(trim(is_array($e) ? ($e['value'] ?? '') : (string) $e)))->filter()->values();
            $affiliate = $emails->map(fn($e) => $affiliates->get($e))->filter()->first();
            $card = $cards->get($d['id']);

            [$group, $detail] = match (true) {
                !$person => ['No Affiliate set on the deal', ''],
                $emails->isEmpty() => ['Affiliate person has no email in Pipedrive', ''],
                !$affiliate => ['No portal affiliate with that email', $emails->implode(' / ')],
                !$card => ['Matched, card not made yet', $affiliate->name],
                $card->trashed() => ['Card hidden (lost or deleted earlier)', $affiliate->name],
                default => [self::OK, $affiliate->name],
            };

            return [
                'id' => (int) $d['id'],
                'business' => Str::limit((string) ($d['org_name'] ?? $d['title'] ?? ''), 60),
                'status' => (string) ($d['status'] ?? ''),
                'affiliate' => (string) ($person['name'] ?? '—'),
                'reason' => $group,
                'detail' => $detail,
            ];
        });

        return [
            'checked' => $rows->count(),
            'summary' => $rows->countBy('reason')->sortDesc()->all(),
            'unmatched' => $rows->where('reason', 'No portal affiliate with that email')
                ->countBy(fn($r) => $r['affiliate'] . ' — ' . $r['detail'])->sortDesc()->all(),
            'missing' => $rows->where('reason', '!=', self::OK)->values()->all(),
        ];
    }
}
