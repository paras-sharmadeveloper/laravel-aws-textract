<?php

namespace App\Console\Commands;

use App\Services\AffiliatePortal\Pipedrive\Coverage;
use App\Services\AffiliatePortal\Pipedrive\PipedriveClient;
use Illuminate\Console\Command;

/** Read-only: which Pipedrive Merchants deals are missing from affiliate boards, and why. */
class AffiliatePortalPipedriveCheck extends Command
{
    protected $signature = 'portal:pipedrive-check {--status=won : won, open or both} {--list : list every deal that is not on a board}';

    protected $description = 'Explain which Pipedrive Merchants deals are missing from affiliate boards, and why';

    public function handle(PipedriveClient $api, Coverage $coverage): int
    {
        if (!$api->configured()) {
            $this->error('Pipedrive sync is off or not configured (AFFILIATE_PORTAL_PIPEDRIVE_SYNC, PIPEDRIVE_API_KEY).');

            return self::FAILURE;
        }

        $statuses = $this->option('status') === 'both' ? ['open', 'won'] : [$this->option('status')];
        $report = $coverage->report($statuses);

        $this->info("Merchants deals checked: {$report['checked']} (" . implode(' + ', $statuses) . ')');
        $this->table(['Reason', 'Deals'], collect($report['summary'])->map(fn($n, $r) => [$r, $n])->values()->all());

        if ($report['unmatched']) {
            $this->line('Affiliate persons in Pipedrive with no portal affiliate of the same email:');
            $this->table(['Pipedrive affiliate — email', 'Deals'], collect($report['unmatched'])->map(fn($n, $who) => [$who, $n])->values()->all());
        }

        if ($this->option('list')) {
            $this->table(['Deal', 'Business', 'Status', 'Affiliate', 'Reason'], collect($report['missing'])
                ->map(fn($r) => [$r['id'], $r['business'], $r['status'], $r['affiliate'], trim($r['reason'] . ($r['detail'] ? ": {$r['detail']}" : ''))])->all());
        }

        return self::SUCCESS;
    }
}
