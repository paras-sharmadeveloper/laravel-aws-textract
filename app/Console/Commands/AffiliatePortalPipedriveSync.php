<?php

namespace App\Console\Commands;

use App\Models\AffiliatePortal\Deal;
use App\Services\AffiliatePortal\Pipedrive\CommissionSync;
use App\Services\AffiliatePortal\Pipedrive\DealPuller;
use App\Services\AffiliatePortal\Pipedrive\DealPusher;
use App\Services\AffiliatePortal\Pipedrive\PipedriveClient;
use Illuminate\Console\Command;

/**
 * Fallback for the webhook (scheduled every 15 minutes): sends portal deals and documents
 * that did not reach Pipedrive yet, refreshes the stage of open deals, and syncs commissions
 * from won deals.
 */
class AffiliatePortalPipedriveSync extends Command
{
    protected $signature = 'portal:pipedrive-sync {--only= : push, stages or commissions}';

    protected $description = 'Sync affiliate portal deals, stages and commissions with Pipedrive';

    public function handle(PipedriveClient $api, DealPusher $pusher, DealPuller $puller, CommissionSync $commissions): int
    {
        if (!$api->configured()) {
            $this->warn('Pipedrive sync is off or not configured.');

            return self::SUCCESS;
        }

        $only = $this->option('only');
        $failed = 0;

        if (!$only || $only === 'push') {
            $pending = Deal::whereNull('lead_id')->where('source', '!=', \App\Services\AffiliatePortal\Pipedrive\DealImporter::SOURCE)->where(fn($q) => $q->whereNull('pipedrive_deal_id')
                ->orWhere(fn($q) => $q->where('stage', '!=', 'referred')->whereHas('documents', fn($d) => $d->whereNull('pipedrive_file_id'))))
                ->orderBy('id')->get();

            foreach ($pending as $deal) {
                try {
                    $pusher->push($deal);
                } catch (\Throwable $e) {
                    $failed++;
                    $this->error("Deal {$deal->id}: {$e->getMessage()}");
                }
            }
            $this->info("Pushed {$pending->count()} deal(s).");

            // Signed merchant applications whose Pipedrive deal could not be made yet
            $signed = \App\Models\MerchantApplication\Application::whereNotNull('signed_at')->whereNull('pipedrive_deal_id')->orderBy('id')->get();
            foreach ($signed as $application) {
                try {
                    app(\App\Services\MerchantApplication\PipedriveApplication::class)->push($application);
                } catch (\Throwable $e) {
                    $failed++;
                    $this->error("Application {$application->id}: {$e->getMessage()}");
                }
            }
            $this->info("Sent {$signed->count()} signed application(s).");
        }

        if (!$only || $only === 'stages') {
            $this->info('Added ' . app(\App\Services\AffiliatePortal\LeadDeals::class)->importAll() . ' lead(s) from affiliate links.');
            $seen = $puller->importAll();
            $this->info('Checked ' . count($seen) . ' open and won Merchants deal(s).');
            $this->info('Refreshed ' . $puller->pullOpen($seen) . ' other linked deal(s).');
        }

        if (!$only || $only === 'commissions') {
            $this->info('Synced ' . $commissions->syncAll() . ' commission(s) from won deals.');
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
