<?php

/*
|--------------------------------------------------------------------------
| DPS Affiliate Portal
|--------------------------------------------------------------------------
|
| Settings for the affiliate portal (/portal). Everything here is new and
| only read by code under App\...\AffiliatePortal.
|
*/

return [

    // Private disk for portal files (resources, deal documents, support screenshots). In production
    // "portal": the S3 bucket submit-portal-bucket. Files saved before keep working from their own
    // disk; `php artisan affiliate-portal:move-files` moves them.
    'disk' => env('AFFILIATE_PORTAL_DISK', 'local'),

    // Per-file upload limit, in kilobytes (matches the 10MB limit of the merchant application)
    'max_upload_kb' => 10240,

    // Google Places (New) for the business search. Falls back to the existing Maps key.
    'google_places_key' => env('GOOGLE_PLACES_API_KEY', env('Google_MAPS_API_KEY')),

    // Minimum Google rating DPS looks for
    'min_rating' => 4.0,

    // GoHighLevel calendar for "Book a call". Leave blank until the account is connected.
    'ghl' => [
        'base_url' => env('GHL_BASE_URL', 'https://services.leadconnectorhq.com'),
        'api_key' => env('GHL_API_KEY'),
        'location_id' => env('GHL_LOCATION_ID'),
        'calendar_id' => env('GHL_CALENDAR_ID'),
        'timezone' => env('GHL_TIMEZONE', 'America/New_York'),
    ],

    // Pipedrive Scheduler booking link shown on Book a call (https://<company>.pipedrive.com/scheduler/...)
    'scheduler_url' => env('PIPEDRIVE_SCHEDULER_URL'),

    // Support requests from the portal are emailed here
    'support_email' => env('AFFILIATE_PORTAL_SUPPORT_EMAIL', 'teams@dpspayments.com'),

    // [TODO] Real account-executive details. Shown on My deals, Book a call and Support.
    'rep' => [
        'name' => env('AFFILIATE_PORTAL_REP_NAME', 'Desh Singh'),
        'email' => env('AFFILIATE_PORTAL_REP_EMAIL', 'info@dpspayments.com'),
        'phone' => env('AFFILIATE_PORTAL_REP_PHONE', '(646) 825-4477'),
    ],

    // Version of the Merchant Program Terms the application is signed against
    'agreement_version' => '2026.12',
];
