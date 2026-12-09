<?php

namespace App\Console\Commands;

use App\Models\Affiliate;
use App\Models\AffiliatePortal\Deal;
use App\Services\AffiliatePortal\Pipedrive\PipedriveClient;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Read-only: why a Merchants deal (open or won) in Pipedrive is or isn't on an affiliate's board.
 * Changes nothing in Pipedrive or the portal.
 */
class AffiliatePortalPipedriveCheck extends Command
{
    protected $signature = 'portal:pipedrive-check {--status=won : won, open or both} {--list : list every deal that is not on a board}';

    protected $description = 'Explain which Pipedrive Merchants deals are missing from affiliate boards, and why';

    public function handle(PipedriveClient $api): int
    {
        if (!$api->configured()) {
            $this->error('Pipedrive sync is off or not configured (AFFILIATE_PORTAL_PIPEDRIVE_SYNC, PIPEDRIVE_API_KEY).');

            return self::FAILURE;
        }

        $key = $api->fieldKey(config('affiliate-portal-pipedrive.fields.affiliate'));
        if (!$key) {
            $this->error('The "' . config('affiliate-portal-pipedrive.fields.affiliate') . '" deal field was not found in Pipedrive.');

            return self::FAILURE;
        }

        $statuses = $this->option('status') === 'both' ? ['open', 'won'] : [$this->option('status')];
        $deals = collect();
        foreach ($statuses as $status) {
            $start = 0;
            do {
                [$rows, $pagination] = $api->page('/deals', ['status' => $status, 'start' => $start, 'limit' => 500]);
                $deals = $deals->merge($rows);
                $start = $pagination['next_start'] ?? 0;
            } while (!empty($pagination['more_items_in_collection']));
        }
        $deals = $deals->where('pipeline_id', (int) config('affiliate-portal-pipedrive.pipeline_id'));

        $affiliates = Affiliate::all()->keyBy(fn($a) => Str::lower(trim((string) $a->email)));
        $cards = Deal::withTrashed()->whereIn('pipedrive_deal_id', $deals->pluck('id'))->get()->keyBy('pipedrive_deal_id');

        $rows = $deals->map(function ($d) use ($key, $affiliates, $cards) {
            $person = is_array($d[$key] ?? null) ? $d[$key] : null;
            $emails = collect($person['email'] ?? [])->map(fn($e) => Str::lower(trim(is_array($e) ? ($e['value'] ?? '') : (string) $e)))->filter();
            $affiliate = $emails->map(fn($e) => $affiliates->get($e))->filter()->first();
            $card = $cards->get($d['id']);

            $reason = match (true) {
                !$person => 'No Affiliate set on the deal',
                $emails->isEmpty() => 'Affiliate person has no email in Pipedrive',
                !$affiliate => 'No portal affiliate with email ' . $emails->implode(' / '),
                !$card => 'Matches ' . $affiliate->name . ', but no card yet (run portal:pipedrive-sync --only=stages)',
                $card->trashed() => 'Card is hidden (was lost or deleted earlier)',
                default => 'OK',
            };

            return [$d['id'], Str::limit((string) ($d['org_name'] ?? $d['title'] ?? ''), 40), $d['status'], $person['name'] ?? '—', $reason];
        });

        $this->info("Merchants deals checked: {$rows->count()} (" . implode(' + ', $statuses) . ')');
        $this->table(['Reason', 'Deals'], $rows->countBy(fn($r) => Str::startsWith($r[4], 'No portal affiliate') ? 'No portal affiliate with that email' : (Str::startsWith($r[4], 'Matches') ? 'Matched, no card yet' : $r[4]))
            ->map(fn($n, $reason) => [$reason, $n])->values()->all());

        $unmatched = $rows->filter(fn($r) => Str::startsWith($r[4], 'No portal affiliate'))->countBy(fn($r) => $r[3] . ' — ' . Str::after($r[4], 'email '));
        if ($unmatched->isNotEmpty()) {
            $this->line('Affiliate persons in Pipedrive with no portal affiliate of the same email:');
            $this->table(['Pipedrive affiliate — email', 'Deals'], $unmatched->sortDesc()->map(fn($n, $who) => [$who, $n])->values()->all());
        }

        if ($this->option('list')) {
            $this->table(['Deal', 'Business', 'Status', 'Affiliate', 'Reason'], $rows->reject(fn($r) => $r[4] === 'OK')->values()->all());
        }

        return self::SUCCESS;
    }
}
