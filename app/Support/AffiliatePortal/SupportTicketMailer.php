<?php

namespace App\Support\AffiliatePortal;

use App\Mail\LeadSubmittedMail;
use App\Models\AffiliatePortal\PortalAccount;
use App\Models\AffiliatePortal\SupportTicket;
use App\Support\MailSettings;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Emails a new support request to the DPS team (affiliate-portal.support_email), with the
 * affiliate's name and email, Reply-To set to the affiliate, and the screenshot attached.
 */
class SupportTicketMailer
{
    public static function send(SupportTicket $ticket, PortalAccount $account): bool
    {
        $to = config('affiliate-portal.support_email');
        $affiliate = $account->affiliate;

        if (!$to) {
            return false;
        }

        // Text: resources/views/emails/admin/support-request.blade.php
        [$subject, $body] = \App\Support\EmailTemplate::render('admin.support-request', [
            'ticket' => $ticket,
            'account' => $account,
            'affiliate' => $affiliate,
        ]);

        try {
            $mail = new LeadSubmittedMail($subject, $body, $affiliate?->email ?: null);

            if ($ticket->attachment_path) {
                $mail->attachFromStorageDisk($ticket->attachment_disk, $ticket->attachment_path, $ticket->attachment_name);
            }

            $settings = MailSettings::all();
            $mailer = Mail::mailer();

            if (MailSettings::configured($settings)) {
                MailSettings::apply($settings);
                $mailer = Mail::mailer('smtp');
            }

            $mailer->to($to)->send($mail);

            return true;
        } catch (\Throwable $e) {
            Log::warning('Affiliate portal support email failed', ['ticket' => $ticket->id, 'error' => $e->getMessage()]);

            return false;
        }
    }
}
