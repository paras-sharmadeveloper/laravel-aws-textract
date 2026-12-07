<?php

/*
|--------------------------------------------------------------------------
| Affiliate portal ↔ Pipedrive
|--------------------------------------------------------------------------
| Portal deals go to Pipedrive as soon as they are submitted, and Pipedrive stage changes
| move the cards on the portal kanban (webhook, plus a scheduled sync as a fallback).
| Won deals become commissions. Uses services.pipedrive.base_url / api_key / owner_id.
| Stage ids belong to the "Merchants" pipeline (checked against the API on 2026-12-07).
*/

return [

    // Switch the whole sync off (tests do, so they never touch the real account)
    'enabled' => (bool) env('AFFILIATE_PORTAL_PIPEDRIVE_SYNC', true),

    // Where new portal deals are created: Merchants → Deal In
    'pipeline_id' => (int) env('AFFILIATE_PORTAL_PIPEDRIVE_PIPELINE_ID', 9),
    'stage_id' => (int) env('AFFILIATE_PORTAL_PIPEDRIVE_STAGE_ID', 77),

    // Pipedrive stage id => kanban column. null = the portal decides (Referred or Docs In,
    // depending on documents); a won deal always goes to Funded.
    'stage_map' => [
        77 => null,            // Deal In
        93 => 'app_out',       // App Sent
        92 => 'app_signed',    // App Signed
        91 => 'app_signed',    // Pitch
        82 => 'app_signed',    // Agreements Out
        81 => 'app_signed',    // Agreements Signed
        78 => 'onboarding',    // Onboarding
        84 => 'onboarding',    // Deployment
        88 => 'funding_queue', // Finance
        85 => 'funded',        // Funded
    ],

    // Deal fields, found by name through the API (the keys are cached for an hour)
    'fields' => [
        'affiliate' => env('AFFILIATE_PORTAL_PIPEDRIVE_AFFILIATE_FIELD', 'Affiliate'),
        'funding' => env('AFFILIATE_PORTAL_PIPEDRIVE_FUNDING_FIELD', 'Funding'),
        // [TODO] Not in Pipedrive yet (2026-12-07): the client is adding a "Commission" deal field.
        // Until it exists, commissions sync with no amount; nothing is calculated here.
        'commission' => env('AFFILIATE_PORTAL_PIPEDRIVE_COMMISSION_FIELD', 'Commission'),
    ],

    // HTTP basic auth that the Pipedrive webhook must send. The webhook is refused while unset.
    'webhook' => [
        'user' => env('PIPEDRIVE_WEBHOOK_USER'),
        'password' => env('PIPEDRIVE_WEBHOOK_PASSWORD'),
    ],
];
