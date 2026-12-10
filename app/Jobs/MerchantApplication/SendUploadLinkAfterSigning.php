<?php

namespace App\Jobs\MerchantApplication;

use App\Models\MerchantApplication\Application;
use App\Services\MerchantApplication\ApplicationService;
use App\Support\AffiliatePortal\PortalMailer;
use App\Support\EmailTemplate;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;

/**
 * As soon as the owner signs: email them the link to upload their documents (once), so nobody
 * has to press "send link". The application's one upload link, the same as "Finish later".
 */
class SendUploadLinkAfterSigning implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 4;

    public function __construct(public int $applicationId) {}

    public function backoff(): array
    {
        return [60, 300, 1800];
    }

    public function handle(ApplicationService $applications): void
    {
        Cache::lock("merchant-application:upload-link:{$this->applicationId}", 120)->block(30, function () use ($applications) {
            $application = Application::find($this->applicationId);

            // Not signed, documents already in, or a link was sent already: nothing to do
            if (!$application || !$application->isSigned() || $application->submitted_at || $application->upload_link_sent_at) {
                return;
            }

            $link = $applications->uploadLinkFor($application);

            // Text: resources/views/emails/merchant/application-upload-link.blade.php
            $sent = PortalMailer::send($application->owner_email, ...EmailTemplate::render('merchant.application-upload-link', [
                'firstName' => $application->owner_first_name,
                'businessName' => $application->business_name,
                'link' => $link,
                'days' => (int) config('merchant-application.upload_link_days'),
            ]));

            if (!$sent) {
                // The queue tries again (backoff above)
                throw new \RuntimeException("The upload link email to application {$application->id} could not be sent.");
            }

            $application->update(['upload_link_sent_at' => now()]);
        });
    }
}
