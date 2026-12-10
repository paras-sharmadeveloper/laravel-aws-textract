<?php

namespace App\Console\Commands;

use App\Models\MerchantApplication\Application;
use App\Services\MerchantApplication\ApplicationService;
use Illuminate\Console\Command;

/**
 * PandaDoc agreements signed from the email, with the application page closed: checked here
 * every few minutes, so the deal still moves on (Pipedrive, confirmation email).
 */
class CheckMerchantAgreements extends Command
{
    protected $signature = 'merchant-application:check-agreements';

    protected $description = 'Check unsigned PandaDoc agreements and move signed applications on';

    public function handle(ApplicationService $applications): int
    {
        $checked = 0;

        Application::query()
            ->where('agreement_provider', 'pandadoc')
            ->whereNotNull('ghl_document_id')
            ->whereNull('signed_at')
            ->where('agreement_sent_at', '>=', now()->subDays(30))
            ->orderBy('agreement_checked_at')
            ->limit(20)
            ->get()
            ->each(function (Application $application) use ($applications, &$checked) {
                $applications->refreshSignature($application, force: true);
                $checked++;
            });

        $this->info("Checked {$checked} agreement(s).");

        return self::SUCCESS;
    }
}
