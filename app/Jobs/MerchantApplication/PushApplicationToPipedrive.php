<?php

namespace App\Jobs\MerchantApplication;

use App\Models\MerchantApplication\Application;
use App\Services\MerchantApplication\PipedriveApplication;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Creates the Pipedrive deal for a signed merchant application. The scheduled
 * portal:pipedrive-sync retries any that failed.
 */
class PushApplicationToPipedrive implements ShouldQueue, ShouldBeUniqueUntilProcessing
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 5;

    public int $timeout = 120;

    public function __construct(public int $applicationId)
    {
        $this->afterCommit();
    }

    public static function dispatchFor(Application $application): void
    {
        if (app(PipedriveApplication::class)->configured()) {
            static::dispatch($application->id);
        }
    }

    public function uniqueId(): string
    {
        return (string) $this->applicationId;
    }

    public function backoff(): array
    {
        return [60, 300, 900, 3600];
    }

    public function handle(PipedriveApplication $pipedrive): void
    {
        if ($application = Application::find($this->applicationId)) {
            $pipedrive->push($application);
            app(\App\Services\AffiliatePortal\Pipedrive\AgreementFiles::class)->attachForApplication($application);
        }
    }
}
