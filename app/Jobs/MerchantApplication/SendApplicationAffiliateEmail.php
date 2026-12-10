<?php

namespace App\Jobs\MerchantApplication;

use App\Mail\LeadSubmittedMail;
use App\Models\Lead;
use App\Models\MerchantApplication\Application;
use App\Support\EmailDesign;
use App\Support\MailSettings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * A merchant applied through an affiliate's link: the affiliate gets the "new submission" email
 * (Integrations → Email, affiliate message) right away, once. The lead made later from the
 * documents does not send it again.
 */
class SendApplicationAffiliateEmail implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 4;

    public function __construct(public int $applicationId) {}

    public function backoff(): array
    {
        return [60, 300, 1800];
    }

    public function handle(): void
    {
        Cache::lock("merchant-application:affiliate-email:{$this->applicationId}", 120)->block(30, function () {
            $application = Application::with('affiliate')->find($this->applicationId);
            $email = $application?->affiliate?->email;

            if (!$application || $application->affiliate_notified_at || !filled($email)) {
                return;
            }

            $settings = MailSettings::all();

            if (!$settings['notify_affiliate']) {
                return;
            }

            if (!MailSettings::configured($settings)) {
                Log::warning('Application affiliate email skipped: SMTP is not configured', ['application' => $application->id]);

                return;
            }

            // The message's placeholders read a lead: one made from the application, not saved
            $lead = new Lead([
                'owner_name' => $application->ownerName(),
                'business_name' => $application->business_name,
                'email' => $application->owner_email,
                'phone' => $application->owner_phone,
                'locations' => $application->locations,
                'new_location' => $application->new_location,
            ]);
            $lead->created_at = $application->created_at;
            $lead->setRelation('affiliate', $application->affiliate);

            MailSettings::apply($settings);
            $values = MailSettings::values($lead, $settings['timezone']);

            $message = (new LeadSubmittedMail(
                MailSettings::render($settings['subject'], $values),
                MailSettings::render($settings['body'], $values),
                $settings['reply_to'] ?: null,
            ))->withDesign(EmailDesign::forLead(false, $values));

            Mail::mailer('smtp')->to($email, $application->affiliate->name)->send($message);

            $application->forceFill(['affiliate_notified_at' => now()])->save();
            Log::info('Application affiliate email sent', ['application' => $application->id]);
        });
    }
}
