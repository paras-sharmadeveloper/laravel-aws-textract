<?php

namespace App\Http\Controllers\AffiliatePortal;

use App\Models\AffiliatePortal\Deal;
use App\Models\AffiliatePortal\DealDocument;
use App\Services\AffiliatePortal\DealService;
use App\Services\AffiliatePortal\PlacesService;
use App\Support\AffiliatePortal\PortalMailer;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DealController extends PortalController
{
    public function __construct(private DealService $deals, private PlacesService $places) {}

    /**
     * My deals: the kanban board. ?deal= opens a deal's panel, ?q= filters the cards.
     */
    public function index(Request $request)
    {
        // Leads sent through the affiliate's link show here too
        app(\App\Services\AffiliatePortal\LeadDeals::class)->importFor($this->affiliateId());

        $all = Deal::forAffiliate($this->affiliateId())->with('documents:id,portal_deal_id,category')->latest('id')->get();

        $term = trim((string) $request->query('q'));
        $visible = $term === '' ? $all : $all->filter(fn(Deal $d) => str_contains(
            mb_strtolower("{$d->business_name} {$d->ownerName()}"),
            mb_strtolower($term)
        ));

        $selected = $request->filled('deal') ? $all->firstWhere('id', (int) $request->query('deal')) : null;
        $selected?->load('events');

        return view('affiliate-portal.deals.index', [
            'account' => $this->account(),
            'columns' => collect(Deal::STAGES)->map(fn($stage, $key) => $stage + [
                'key' => $key,
                'deals' => $visible->where('stage', $key)->values(),
            ]),
            'stats' => [
                'total' => $all->count(),
                'active' => $all->reject->isClosed()->count(),
                'funded' => $all->filter->isFunded()->count(),
                'lost' => $all->filter->isLost()->count(),
                'waiting' => $all->filter->isWaitingOnAffiliate()->count(),
            ],
            'term' => $term,
            'selected' => $selected,
        ]);
    }

    public function create()
    {
        return view('affiliate-portal.deals.create', [
            'account' => $this->account(),
            'placesEnabled' => $this->places->configured(),
            'asksAgreement' => app(\App\Services\AffiliatePortal\DealAgreement::class)->enabled(),
            'rating' => $this->places->remembered(old('place_id'))['rating'] ?? null,
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $place = $this->places->remembered($data['place_id'] ?? null);

        if (($data['place_id'] ?? null) && !$place) {
            throw ValidationException::withMessages(['business_name' => 'Search for the business again and pick it from the list.']);
        }

        if ($this->deals->alreadySubmitted($data['place_id'] ?? null)) {
            throw ValidationException::withMessages(['business_name' => 'This business was already submitted to DPS.']);
        }

        if ($place) {
            // Name and address are locked to the Google result
            $data['business_name'] = $place['name'];
            $data['address'] = $place['address'];
            $data['google_rating'] = $place['rating'];
            $data['google_types'] = $place['types'];
        }

        $deal = $this->deals->create($this->affiliateId(), $data);
        \App\Jobs\AffiliatePortal\SyncDealToPipedrive::dispatchFor($deal);

        // Minimum rating or higher: the agreement always goes. Below it, or no rating: only when the affiliate said yes
        if ((float) $deal->google_rating >= (float) config('affiliate-portal.min_rating') || $request->boolean('send_agreement')) {
            app(\App\Services\AffiliatePortal\DealAgreement::class)->queue($deal);
        }

        return redirect()->route('portal.deals.documents', $deal);
    }

    /** Step 2: choose how the documents come in. */
    public function documents(int $deal)
    {
        return view('affiliate-portal.deals.documents', [
            'account' => $this->account(),
            'deal' => $this->findDeal($deal)->load('documents'),
        ]);
    }

    public function chooseMethod(Request $request, int $deal)
    {
        $deal = $this->findDeal($deal);
        $data = $request->validate([
            'method' => ['required', Rule::in(Deal::DOCUMENT_METHODS)],
            'owner_phone' => 'nullable|required_if:method,link|string|max:30',
            'owner_email' => 'nullable|required_if:method,link|email|max:255',
        ], ['owner_email.required_if' => 'Add the email to send the link to.', 'owner_phone.required_if' => 'Add the cell to send the link to.']);

        if ($data['method'] !== 'now') \App\Support\AffiliatePortal\DocumentsPending::notify($deal, $data['method']);

        return match ($data['method']) {
            'now' => redirect()->route('portal.deals.upload', $deal),
            'link' => $this->sendOwnerLink($deal, $data['owner_email'], $this->phoneDigits($data['owner_phone'])),
            'later' => tap(redirect()->route('portal.deals.index'), fn() => $deal->update(['documents_method' => 'later']))
                ->with('success', "{$deal->business_name} is saved. Upload the documents anytime from its card."),
        };
    }

    public function resendLink(int $deal)
    {
        $deal = $this->findDeal($deal);

        return $this->sendOwnerLink($deal, $deal->owner_email, $deal->owner_phone);
    }

    /** "Upload now" screen. */
    public function upload(int $deal)
    {
        return view('affiliate-portal.deals.upload', [
            'account' => $this->account(),
            'deal' => $this->findDeal($deal)->load('documents'),
        ]);
    }

    public function setNewLocation(Request $request, int $deal)
    {
        $deal = $this->findDeal($deal);
        $deal->update(['new_location' => $request->validate(['new_location' => 'required|boolean'])['new_location']]);

        return $request->expectsJson()
            ? response()->json($this->progress($deal->load('documents')))
            : back();
    }

    /** One file per request, so the page can show progress and errors per file. */
    public function storeFile(Request $request, int $deal)
    {
        $deal = $this->findDeal($deal);
        $request->validate([
            'category' => ['required', Rule::in(array_keys(DealDocument::CATEGORIES))],
            'file' => 'required|file|max:' . config('affiliate-portal.max_upload_kb'),
        ], [
            'file.max' => 'Too large · max 10MB',
            'file.uploaded' => 'Too large · max 10MB',
        ]);

        $document = $this->deals->addDocument($deal, $request->input('category'), $request->file('file'));

        if (!$request->expectsJson()) {
            return back()->with('success', "{$document->original_name} uploaded.");
        }

        return response()->json([
            'document' => $this->documentJson($document),
            'progress' => $this->progress($deal->load('documents')),
        ], 201);
    }

    public function destroyFile(Request $request, int $deal, int $document)
    {
        $deal = $this->findDeal($deal);
        $this->deals->removeDocument($deal->documents()->findOrFail($document));

        return $request->expectsJson()
            ? response()->json(['progress' => $this->progress($deal->load('documents'))])
            : back()->with('success', 'File removed.');
    }

    public function submitDocuments(int $deal)
    {
        $deal = $this->deals->submitDocuments($this->findDeal($deal));

        return redirect()->route('portal.deals.index', ['deal' => $deal->id])
            ->with('success', "Documents submitted. {$deal->business_name} is in {$deal->stageLabel()}.");
    }

    private function sendOwnerLink(Deal $deal, string $email, string $phone)
    {
        $deal->update(['owner_email' => $email, 'owner_phone' => $phone]);
        $token = $this->deals->issueOwnerLink($deal);
        $affiliateName = $this->account()->affiliate->name;

        // Text: resources/views/emails/merchant/referral-upload-link.blade.php
        $sent = PortalMailer::send($email, ...\App\Support\EmailTemplate::render('merchant.referral-upload-link', [
            'firstName' => $deal->owner_first_name,
            'affiliateName' => $affiliateName,
            'link' => route('portal.owner.show', $token),
        ]));
        // [TODO] Also text the link to $phone once an SMS provider is chosen.

        return redirect()->route('portal.deals.index', ['deal' => $deal->id])->with(
            $sent ? 'success' : 'error',
            $sent ? "We emailed {$deal->owner_first_name} a secure upload link." : 'The link is ready, but the email could not be sent. Check the email settings or try again.'
        );
    }

    private function validated(Request $request): array
    {
        $request->merge([
            'owner_phone' => $this->phoneDigits($request->input('owner_phone')),
            'place_id' => $request->input('place_id') ?: null,
        ]);

        return $request->validate([
            'place_id' => 'nullable|string|max:255',
            'business_name' => 'required|string|max:255',
            'address' => 'required|string|max:500',
            'business_type' => ['required', Rule::in(Deal::BUSINESS_TYPES)],
            'locations' => 'required|integer|min:1|max:1000',
            'owner_first_name' => 'required|string|max:100',
            'owner_last_name' => 'required|string|max:100',
            'owner_phone' => ['required', 'regex:/^\d{10}$/'],
            'owner_email' => 'required|email|max:255',
            'card_sales_50k' => 'boolean',
            'open_to_switch' => 'boolean',
            'notes' => 'nullable|string|max:2000',
        ], [
            'owner_phone.regex' => 'Enter a 10-digit US cell number.',
        ], [
            'owner_first_name' => 'first name',
            'owner_last_name' => 'last name',
            'owner_phone' => 'cell phone',
            'owner_email' => 'email',
        ]) + ['card_sales_50k' => false, 'open_to_switch' => false];
    }

    private function phoneDigits(?string $phone): string
    {
        $digits = preg_replace('/\D/', '', (string) $phone);

        return strlen($digits) === 11 && $digits[0] === '1' ? substr($digits, 1) : $digits;
    }

    private function documentJson(DealDocument $document): array
    {
        return [
            'id' => $document->id,
            'category' => $document->category,
            'name' => $document->original_name,
            'size' => $document->sizeLabel(),
        ];
    }

    private function progress(Deal $deal): array
    {
        return [
            'slots' => $deal->documentProgress(),
            'uploaded' => $deal->requiredUploaded(),
            'total' => $deal->requiredTotal(),
            'complete' => $deal->hasAllRequiredDocuments(),
        ];
    }
}
