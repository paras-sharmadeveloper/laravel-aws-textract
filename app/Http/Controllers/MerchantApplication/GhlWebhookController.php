<?php

namespace App\Http\Controllers\MerchantApplication;

use App\Http\Controllers\Controller;
use App\Models\MerchantApplication\Application;
use App\Services\MerchantApplication\ApplicationService;
use Illuminate\Http\Request;

/**
 * Called by the GHL workflow "Documents & Contracts: Document signed" → Webhook.
 * The payload is only a hint: the signature is always confirmed with the GHL API.
 */
class GhlWebhookController extends Controller
{
    public function __invoke(Request $request, ApplicationService $applications)
    {
        $secret = (string) config('merchant-application.ghl.webhook_secret');

        abort_if($secret === '', 404);
        abort_unless(hash_equals($secret, (string) $request->header('X-Webhook-Secret')), 401);

        $documentId = $this->first($request, ['document_id', 'documentId', 'document.id', 'document._id']);
        $contactId = $this->first($request, ['contact_id', 'contactId', 'contact.id']);

        if (!$documentId && !$contactId) {
            return response()->noContent();
        }

        Application::whereNull('signed_at')
            ->whereNotNull('ghl_document_id')
            ->where(fn($q) => $q
                ->when($documentId, fn($q) => $q->orWhere('ghl_document_id', $documentId))
                ->when($contactId, fn($q) => $q->orWhere('ghl_contact_id', $contactId)))
            ->latest('id')
            ->limit(5)
            ->get()
            ->each(fn(Application $application) => $applications->refreshSignature($application, force: true));

        return response()->noContent();
    }

    private function first(Request $request, array $keys): ?string
    {
        foreach ($keys as $key) {
            $value = data_get($request->all(), $key);

            if (is_string($value) && $value !== '' && strlen($value) <= 100) {
                return $value;
            }
        }

        return null;
    }
}
