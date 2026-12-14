<?php

namespace App\Http\Controllers\AffiliatePortal;

use App\Http\Controllers\Controller;
use App\Services\AffiliatePortal\DealService;
use Illuminate\Http\Request;

/**
 * The owner's secure link: remove a file the owner uploaded. Only their own uploads
 * (not what the affiliate added), and only until the documents are submitted.
 */
class OwnerFileController extends Controller
{
    public function __construct(private DealService $deals) {}

    public function destroy(Request $request, string $token, int $document)
    {
        $deal = DealService::findByOwnerToken($token);
        abort_unless($deal, 404);

        if ($deal->stage !== 'referred' && !$deal->needsDocuments()) {
            $message = 'Your documents were already submitted, so files can no longer be removed.';

            return $request->expectsJson() ? response()->json(['message' => $message], 409) : back()->with('error', $message);
        }

        $file = $deal->documents()->where('uploaded_by', 'owner')->findOrFail($document);
        $this->deals->removeDocument($file);
        $deal->load('documents');

        return $request->expectsJson()
            ? response()->json(['progress' => [
                'slots' => $deal->documentProgress(),
                'uploaded' => $deal->requiredUploaded(),
                'total' => $deal->requiredTotal(),
                'complete' => $deal->hasAllRequiredDocuments(),
            ]])
            : back()->with('success', "{$file->original_name} removed.");
    }
}
