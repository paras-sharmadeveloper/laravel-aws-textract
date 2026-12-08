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

            $mailer->to($application->owner_email)->send(new ApplicationSignedMail(
                "Your DPS Payments agreement is signed",
                implode("\n\n", [
                    "Hi {$application->owner_first_name},",
                    "Thank you for signing the Merchant Program Application and Agreement for {$application->business_name}. Your confirmation is attached for your records: it lists the details you submitted and when you signed.",
                    "Next step: upload the owner's ID and the last 3 months of bank and processing statements on your application page, so we can review your funding.",
                    "Questions? Just reply to this email.",
                    "DPS Payments",
                ]),
                $pdf->render($application),
                'DPS-Agreement-Confirmation-' . Str::slug($application->business_name) . '.pdf',
            ));

            $application->forceFill(['confirmation_sent_at' => now()])->save();
        });
    }
}
