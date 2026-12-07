<?php

namespace App\Http\Controllers\AffiliatePortal;

use App\Http\Controllers\Controller;
use App\Models\AffiliatePortal\Deal;
use App\Models\AffiliatePortal\DealDocument;
use App\Services\AffiliatePortal\DealService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The owner's secure upload link (/u/{token}). No login: the token is the key,
 * and it only ever reaches the one deal it was made for.
 */
class OwnerUploadController extends Controller
{
    public function __construct(private DealService $deals) {}

    public function show(string $token)
    {
        $deal = $this->deal($token)->load('documents', 'affiliate');

        if (!$deal->owner_link_opened_at) {
            $deal->update(['owner_link_opened_at' => now()]);
        }

        return view('affiliate-portal.owner.upload', ['deal' => $deal, 'token' => $token]);
    }

    public function store(Request $request, string $token)
    {
        $deal = $this->deal($token);
        $request->validate([
            'category' => ['required', Rule::in(array_keys(DealDocument::CATEGORIES))],
            'file' => 'required|file|max:' . config('affiliate-portal.max_upload_kb'),
        ], ['file.max' => 'Too large · max 10MB', 'file.uploaded' => 'Too large · max 10MB']);

        $document = $this->deals->addDocument($deal, $request->input('category'), $request->file('file'), 'owner');
        $deal->load('documents');

        $payload = [
            'document' => ['id' => $document->id, 'category' => $document->category, 'name' => $document->original_name, 'size' => $document->sizeLabel()],
            'progress' => ['slots' => $deal->documentProgress(), 'uploaded' => $deal->requiredUploaded(), 'total' => $deal->requiredTotal(), 'complete' => $deal->hasAllRequiredDocuments()],
        ];

        return $request->expectsJson() ? response()->json($payload, 201) : back()->with('success', "{$document->original_name} uploaded.");
    }

    public function submit(string $token)
    {
        $deal = $this->deals->submitDocuments($this->deal($token));

        return redirect()->route('portal.owner.show', $token)->with('success', 'Thank you. Your documents are in and DPS is reviewing them.');
    }

    private function deal(string $token): Deal
    {
        $deal = DealService::findByOwnerToken($token);
        abort_unless($deal, 404);

        return $deal;
    }
}
