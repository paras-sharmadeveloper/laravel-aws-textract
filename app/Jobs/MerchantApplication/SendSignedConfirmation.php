<?php

namespace App\Jobs\MerchantApplication;

use App\Mail\MerchantApplication\ApplicationSignedMail;
use App\Models\MerchantApplication\Application;
use App\Services\MerchantApplication\AgreementCopyPdf;
use App\Support\MailSettings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/** Once the agreement is signed: email the applicant a confirmation with the PDF copy (once). */
class SendSignedConfirmation implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 4;

    public function __construct(public int $applicationId) {}

    public function backoff(): array
    {
        return [60, 300, 1800];
    }

    public function handle(AgreementCopyPdf $pdf): void
    {
        Cache::lock("merchant-application:confirmation:{$this->applicationId}", 120)->block(30, function () use ($pdf) {
            $application = Application::find($this->applicationId);

            if (!$application || !$application->isSigned() || $application->confirmation_sent_at) {
                return;
            }

            $settings = MailSettings::all();
            $mailer = Mail::mailer();
            if (MailSettings::configured($settings)) {
                MailSettings::apply($settings);
                $mailer = Mail::mailer('smtp');
            }

            // PandaDoc: the signed agreement itself, as PandaDoc keeps it. If PandaDoc is not ready
            // yet, this throws and the queue tries again (backoff above). GHL: our PDF confirmation.
            $original = $application->agreement_provider === 'pandadoc';
            $attachment = $original
                ? app(\App\Services\MerchantApplication\PandaDocService::class)->download($application->ghl_document_id)
                : $pdf->render($application);

            // Text: resources/views/emails/merchant/agreement-signed.blade.php
            [$subject, $body] = \App\Support\EmailTemplate::render('merchant.agreement-signed', [
                'firstName' => $application->owner_first_name,
                'businessName' => $application->business_name,
                // The link to upload the documents, unless they are in already
                'link' => $application->submitted_at ? null : app(\App\Services\MerchantApplication\ApplicationService::class)->uploadLinkFor($application),
                'days' => (int) config('merchant-application.upload_link_days'),
                'signedCopy' => $original,
            ]);

            $mailer->to($application->owner_email)->send(new ApplicationSignedMail(
                $subject,
                $body,
                $attachment,
                ($original ? 'DPS-Merchant-Agreement-' : 'DPS-Agreement-Confirmation-') . Str::slug($application->business_name) . '.pdf',
            ));

            $application->forceFill(['confirmation_sent_at' => now()])->save();
        });
    }
}
