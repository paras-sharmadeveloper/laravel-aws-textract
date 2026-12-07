<?php

namespace App\Support\AffiliatePortal;

use App\Mail\LeadSubmittedMail;
use App\Support\MailSettings;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Plain portal emails (reset links, owner upload links, email confirmation), sent through
 * the SMTP settings from Integrations → Email when they are set, else the default mailer.
 */
class PortalMailer
{
    public static function send(string $to, string $subject, string $body): bool
    {
        try {
            $settings = MailSettings::all();
            $mailer = Mail::mailer();

            if (MailSettings::configured($settings)) {
                MailSettings::apply($settings);
                $mailer = Mail::mailer('smtp');
            }

            $mailer->to($to)->send(new LeadSubmittedMail($subject, $body));

            return true;
        } catch (\Throwable $e) {
            Log::warning('Affiliate portal email failed', ['subject' => $subject, 'error' => $e->getMessage()]);

            return false;
        }
    }
}
