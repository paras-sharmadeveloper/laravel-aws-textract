<?php

namespace App\Http\Controllers\AffiliatePortal;

use App\Http\Controllers\Controller;
use App\Jobs\AffiliatePortal\PullDealFromPipedrive;
use Illuminate\Http\Request;

/**
 * Pipedrive deal webhook (any "deal" event). Checks HTTP basic auth, then queues a fresh
 * read of the deal; the payload itself is never trusted for stage or money values.
 * Works with webhooks v1 ("current") and v2 ("data").
 */
class PipedriveWebhookController extends Controller
{
    public function __invoke(Request $request)
    {
        $user = (string) config('affiliate-portal-pipedrive.webhook.user');
        $password = (string) config('affiliate-portal-pipedrive.webhook.password');

        if ($user === '' || $password === ''
            || !hash_equals($user, (string) $request->getUser())
            || !hash_equals($password, (string) $request->getPassword())) {
            return response()->json(['ok' => false], 401, ['WWW-Authenticate' => 'Basic']);
        }

        $entity = $request->input('meta.entity', $request->input('meta.object'));
        $id = (int) ($request->input('data.id') ?? $request->input('current.id') ?? $request->input('previous.id') ?? $request->input('meta.entity_id') ?? $request->input('meta.id') ?? 0);

        if ($entity === 'deal' && $id > 0 && config('affiliate-portal-pipedrive.enabled')) {
            PullDealFromPipedrive::dispatch($id);
        }

        // A renamed owner or a moved business: refresh the cards on their deals
        if (in_array($entity, ['person', 'organization'], true) && $id > 0 && config('affiliate-portal-pipedrive.enabled')) {
            \App\Jobs\AffiliatePortal\PullContactDealsFromPipedrive::dispatch($entity, $id);
        }

        return response()->json(['ok' => true]);
    }
}
