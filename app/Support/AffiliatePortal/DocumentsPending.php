<?php

namespace App\Support\AffiliatePortal;

use App\Models\AffiliatePortal\Deal;
use App\Models\AffiliatePortal\PortalNotification;

/**
 * "Documents still needed" reminders on the Notifications screen. Added when a deal is saved
 * without its documents, and taken off the "waiting on you" list once the deal moves on.
 */
class DocumentsPending
{
    public static function notify(Deal $deal, string $method): void
    {
        if (!$deal->affiliate_id || $deal->stage !== 'referred') {
            return;
        }

        $open = PortalNotification::where('portal_deal_id', $deal->id)->where('waiting_on_you', true)
            ->where('title', 'like', 'Documents needed%')->exists();

        if ($open) {
            return;
        }

        PortalNotification::create([
            'affiliate_id' => $deal->affiliate_id,
            'portal_deal_id' => $deal->id,
            'title' => "Documents needed for {$deal->business_name}",
            'body' => $method === 'link'
                ? 'We sent the owner an upload link. You can also upload the documents yourself from the deal card.'
                : 'Upload the documents from the deal card so we can start the review.',
            'waiting_on_you' => true,
        ]);
    }

    public static function clear(Deal $deal): void
    {
        PortalNotification::where('portal_deal_id', $deal->id)->where('waiting_on_you', true)
            ->where('title', 'like', 'Documents needed%')->update(['waiting_on_you' => false]);
    }
}
