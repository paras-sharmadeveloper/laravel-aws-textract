<?php

/*
|--------------------------------------------------------------------------
| AFFILIATE PORTAL: Resources page links
|--------------------------------------------------------------------------
| [TODO] The content behind these is not written yet. Put a link (PDF, Google Doc, page)
| in the env variable and the card turns into an "Open" button; empty shows "Coming soon".
| "Your landing page" and the explainer video come from the affiliate's own landing page.
*/

return [
    'intro_templates' => env('AFFILIATE_RESOURCE_INTRO_TEMPLATES_URL'),
    'one_pager' => env('AFFILIATE_RESOURCE_ONE_PAGER_URL'),
    'who_qualifies' => env('AFFILIATE_RESOURCE_WHO_QUALIFIES_URL'),
    'document_checklist' => env('AFFILIATE_RESOURCE_DOCUMENT_CHECKLIST_URL'),
    'funding_levels' => env('AFFILIATE_RESOURCE_FUNDING_LEVELS_URL'),
    'google_rating' => env('AFFILIATE_RESOURCE_GOOGLE_RATING_URL'),
    'commission_terms' => env('AFFILIATE_RESOURCE_COMMISSION_TERMS_URL'),
    'program_terms' => env('AFFILIATE_RESOURCE_PROGRAM_TERMS_URL'),
];
