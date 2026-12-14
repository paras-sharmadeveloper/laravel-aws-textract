<?php

namespace App\Http\Controllers\MerchantApplication;

use App\Http\Controllers\Controller;
use App\Models\MerchantApplication\Application;
use App\Services\MerchantApplication\ApplicationService;
use Illuminate\Http\Request;

/**
 * PandaDoc webhook (Developer Dashboard → Webhooks, event "Document state changed").
 * Signed with the subscription's shared key: ?signature= is the HMAC-SHA256 (hex) of the raw body.
 * The payload is only a hint: the document's state is always read again from the PandaDoc API,
 * which also sends a new draft and marks a completed one signed (Pipedrive, confirmation email).
 */
class PandaDocWebhookController extends Controller
{
    public function __invoke(Request $request, ApplicationService $applications)
    {
        $key = (string) config('merchant-application.pandadoc.webhook_key');

        abort_if($key === '', 404);
        abort_unless(hash_equals(hash_hmac('sha256', $request->getContent(), $key), (string) $request->query('signature')), 403);

        // The body is a list of events: [{"event": "...", "data": {"id": "...", "status": "..."}}]
        $ids = collect(json_decode($request->getContent(), true) ?: [])
            ->map(fn($event) => is_array($event) ? data_get($event, 'data.id') : null)
            ->filter(fn($id) => is_string($id) && $id !== '' && strlen($id) <= 100)
            ->unique()
            ->take(20);

        if ($ids->isNotEmpty()) {
            app(\App\Services\AffiliatePortal\DealAgreement::class)->checkDocuments($ids);
            Application::where('agreement_provider', 'pandadoc')
                ->whereNull('signed_at')
                ->whereIn('ghl_document_id', $ids)
                ->get()
                ->each(fn(Application $application) => $applications->refreshSignature($application, force: true));
        }

        return response()->noContent();
    }
}
