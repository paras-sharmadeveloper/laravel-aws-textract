<?php

/*
|--------------------------------------------------------------------------
| Merchant Application (3 steps)
|--------------------------------------------------------------------------
|
| Settings for the merchant application at / and /{affiliate-slug}:
| 1 Your business, 2 Review and Sign (GoHighLevel), 3 Documents.
| Only read by code under App\...\MerchantApplication.
|
*/

return [

    // Google Places (New) key. Server-side only, never sent to the browser.
    'google_places_key' => env('GOOGLE_PLACES_API_KEY', env('Google_MAPS_API_KEY')),

    // Google place types that count as hospitality. Every other result is dropped.
    'place_types' => ['restaurant', 'bar', 'cafe', 'bakery', 'night_club', 'meal_takeaway', 'meal_delivery'],

    // Lowest Google rating that can apply. A business with no rating cannot apply.
    'min_rating' => 4.0,

    // Establishment type dropdown, chosen by the applicant
    'establishment_types' => [
        'Casual / Sit-down', 'Fine dining', 'Quick service', 'Café / Bakery', 'Bar / Cocktail bar', 'Nightclub',
        'Catering only', 'Ghost kitchen', 'Food hall', 'Food truck', 'Other',
    ],

    // Types that pass the "Eligible type" check. Not eligible: Catering only, Ghost kitchen, Food truck (and Other)
    'eligible_types' => [
        'Casual / Sit-down', 'Fine dining', 'Quick service', 'Café / Bakery', 'Bar / Cocktail bar', 'Nightclub',
        'Food hall',
    ],

    // Show the "Merchant Program Application and Agreement" preview on Review & sign (off for now)
    'agreement_preview' => false,

    // Version of the Merchant Program Terms the agreement is signed against
    'agreement_version' => '2026.12',

    // The "agreement signed" email to the owner (signed PDF attached, upload link). Off for now.
    'signed_email' => (bool) env('MERCHANT_SIGNED_EMAIL', false),

    // Dates on the application pages
    'timezone' => 'America/New_York',

    // "Finish later" upload link
    'upload_link_days' => 7,

    // Where the agreement is sent from: 'pandadoc' or 'ghl' (GHL Documents & Contracts, as before)
    'agreement_provider' => env('AGREEMENT_PROVIDER', 'pandadoc'),

    // PandaDoc: the Merchant Program Application and Agreement, made from a template with Step 1 filled in
    'pandadoc' => [
        'base_url' => env('PANDADOC_BASE_URL', 'https://api.pandadoc.com/public/v1'),
        'api_key' => env('PANDADOC_API_KEY'),
        'template_id' => env('PANDADOC_TEMPLATE_ID', '9i5vpM3Czst3WorTwxTVDQ'),
        // Template role the owner signs as
        'signer_role' => env('PANDADOC_SIGNER_ROLE', 'Client'),
        // Workspace member the agreement is sent as (their name is on PandaDoc's email). Empty: the
        // API key's owner sends it, as before. Any member of the workspace works with the same key.
        'sender_email' => env('PANDADOC_SENDER_EMAIL'),
        // Template field the Step 1 "Amount requested" goes into (the field's name in the PandaDoc template)
        'amount_field' => env('PANDADOC_AMOUNT_FIELD', 'Deal.Amount_Requested'),
        // Shared key of the webhook (Developer Dashboard → Webhooks), for /webhooks/pandadoc
        'webhook_key' => env('PANDADOC_WEBHOOK_KEY'),
        // Seconds Step 1 waits for PandaDoc to finish the document, so Step 2 opens with the link
        'wait_seconds' => 6,
    ],

    // GoHighLevel: contact, pipeline check and the agreement (Documents & Contracts)
    'ghl' => [
        'base_url' => env('GHL_BASE_URL', 'https://services.leadconnectorhq.com'),
        'api_key' => env('GHL_API_KEY'),
        'location_id' => env('GHL_LOCATION_ID'),
        // [TODO] Confirm against the live account: the API version the Private Integration accepts
        'version' => env('GHL_API_VERSION', '2021-07-28'),
        // Documents & Contracts template for the Merchant Program Application and Agreement
        'agreement_template_id' => env('GHL_AGREEMENT_TEMPLATE_ID'),
        // GHL user the agreement is sent from
        'user_id' => env('GHL_USER_ID'),
        // Shared secret the "Document signed" workflow webhook sends in the X-Webhook-Secret header
        'webhook_secret' => env('GHL_WEBHOOK_SECRET'),
        // Tag put on contacts this form creates
        'contact_tag' => 'merchant-application',
        // Contact custom fields filled from Step 1 (by GHL field key), so the agreement template's
        // merge tags ({{contact.establishment_type}} and so on) come out filled in
        'contact_fields' => [
            'business_name' => 'contact.business_name',
            'dba' => 'contact.dba',
            'street' => 'contact.business_street_address',
            'city' => 'contact.business_city',
            'postal_code' => 'contact.business_zip_code',
            'establishment_type' => 'contact.establishment_type',
            'locations' => 'contact.locations',
            'representative' => 'contact.dps_representative',
            'application_date' => 'contact.application_date',
        ],
    ],

    // Pipedrive (uses the portal's Pipedrive connection and its Merchants pipeline)
    'pipedrive' => [
        // Stage the deal is created in once the agreement is signed: Merchants → App Signed
        'stage_id' => (int) env('MERCHANT_APPLICATION_PIPEDRIVE_STAGE_ID', 92),
        // Shown when the picked address already has a deal in Pipedrive
        'existing_message' => 'This business is already in our system. If you think this is a mistake, contact us.',
    ],
];
