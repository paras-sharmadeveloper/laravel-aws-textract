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

    // Show each kanban column's Pipedrive stages on My deals (hidden from affiliates)
    'show_stage_map' => false,

    // Names of the Merchants stages above, shown under each kanban column when switched on
    'stage_names' => [
        77 => 'Deal In', 93 => 'App Sent', 92 => 'App Signed', 91 => 'Pitch', 82 => 'Agreements Out',
        81 => 'Agreements Signed', 78 => 'Onboarding', 84 => 'Deployment', 88 => 'Finance', 85 => 'Funded',
    ],

    // Deal fields, found by name through the API (the keys are cached for an hour)
    'fields' => [
        'affiliate' => env('AFFILIATE_PORTAL_PIPEDRIVE_AFFILIATE_FIELD', 'Affiliate'),
        'funding' => env('AFFILIATE_PORTAL_PIPEDRIVE_FUNDING_FIELD', 'Funding'),
        // Each deal's commission, set by DPS in Pipedrive (monetary). Never calculated here.
        'commission' => env('AFFILIATE_PORTAL_PIPEDRIVE_COMMISSION_FIELD', 'Affiliate Commission'),
    ],

    // HTTP basic auth that the Pipedrive webhook must send. The webhook is refused while unset.
    'webhook' => [
        'user' => env('PIPEDRIVE_WEBHOOK_USER'),
        'password' => env('PIPEDRIVE_WEBHOOK_PASSWORD'),
    ],
];
