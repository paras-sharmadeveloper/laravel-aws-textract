<?php

namespace App\Http\Controllers\MerchantApplication;

use App\Http\Controllers\Controller;
use App\Http\Controllers\MerchantApplication\Concerns\DocumentEndpoints;
use App\Models\Affiliate;
use App\Models\MerchantApplication\Application;
use App\Services\MerchantApplication\ApplicationService;
use App\Services\MerchantApplication\BusinessSearchService;
use App\Services\MerchantApplication\DocumentStorage;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The 3-step merchant application. /apply/{uuid} is only open in the browser that started
 * the application, or after opening the emailed "finish later" link.
 */
class ApplicationController extends Controller
{
    use DocumentEndpoints;

    private const SESSION_KEY = 'merchant_applications';

    public function __construct(
        private ApplicationService $applications,
        private BusinessSearchService $places,
        private DocumentStorage $storage,
    ) {}

    /** Step 1 submitted from / or /{affiliate-slug}. */
    public function store(Request $request)
    {
        [$input, $place] = $this->validatedBusiness($request);

        $application = $this->applications->saveBusiness($input, $place, Affiliate::findActiveBySlug($request->input('affiliate')));
        $this->remember($request, $application);

        return $this->toApplication($request, $application);
    }

    /** Back to Step 1 before signing: change the details and get a new agreement. */
    public function update(Request $request, Application $application)
    {
        $this->authorizeAccess($request, $application);

        if ($application->isSigned()) {
            throw ValidationException::withMessages(['business' => 'The agreement is already signed, so these details can no longer change.']);
        }

        [$input, $place] = $this->validatedBusiness($request);
        $this->applications->saveBusiness($input, $place, null, $application);

        return $this->toApplication($request, $application);
    }

    public function show(Request $request, Application $application)
    {
        if (!$this->hasAccess($request, $application)) {
            return response()->view('merchant-application.locked', ['application' => $application], 403);
        }

        $step = $application->currentStep();

        // "Change details" from Step 2 shows the Step 1 form again until the agreement is signed
        if ($step === 2 && $request->boolean('edit')) {
            $step = 1;
        }

        return view('merchant-application.show', [
            'application' => $application->load('files', 'affiliate'),
            'affiliate' => $application->affiliate,
            'step' => $step,
        ]);
    }

    /** Polled by Step 2 until the agreement is signed. */
    public function status(Request $request, Application $application)
    {
        $this->authorizeAccess($request, $application);
        $this->applications->refreshSignature($application);

        return response()->json($this->statusJson($application));
    }

    /** "Try again" after GHL failed to create the contact or the agreement. */
    public function retryAgreement(Request $request, Application $application)
    {
        $this->authorizeAccess($request, $application);
        $this->applications->prepareAgreement($application);

        return $request->expectsJson()
            ? response()->json($this->statusJson($application))
            : redirect()->route('apply.show', $application);
    }

    /** Step 3 "Finish later": email a secure upload link. */
    public function later(Request $request, Application $application)
    {
        $this->authorizeAccess($request, $application);

        return $this->sendLink($request, $application);
    }

    /**
     * From the locked page: email a fresh link to the owner's email on file. Says the same
     * thing whether or not it was sent, so the page reveals nothing about the application.
     */
    public function emailLink(Request $request, Application $application)
    {
        if ($application->isSigned() && !$application->isComplete()) {
            $this->applications->sendUploadLink($application);
        }

        return back()->with('success', 'If this application is waiting for documents, we emailed a secure link to the owner.');
    }

    /** The emailed "finish later" link. */
    public function link(Request $request, string $token)
    {
        $application = ApplicationService::findByUploadToken($token);

        if (!$application) {
            return response()->view('merchant-application.link-expired', [], 410);
        }

        $this->remember($request, $application);

        return redirect()->route('apply.show', $application);
    }

    public function submit(Request $request, Application $application)
    {
        $this->authorizeAccess($request, $application);
        $this->applications->submit($application);

        return $request->expectsJson()
            ? response()->json(['redirect' => route('apply.show', $application)])
            : redirect()->route('apply.show', $application);
    }

    /** @return array{0: array, 1: array} validated input and the Google place */
    private function validatedBusiness(Request $request): array
    {
        $request->merge(['owner_phone' => $this->phoneDigits($request->input('owner_phone'))]);
        // "$50,000" or "50000.00" → 50000 (whole dollars)
        if (filled($request->input('amount_requested'))) {
            $amount = preg_replace('/[^\d.]/', '', (string) $request->input('amount_requested'));
            $request->merge(['amount_requested' => is_numeric($amount) ? (string) (int) round((float) $amount) : $request->input('amount_requested')]);
        }

        $input = $request->validate([
            'place_id' => 'required|string|max:300',
            'establishment_type' => ['required', Rule::in(config('merchant-application.establishment_types'))],
            'locations' => 'required|integer|min:1|max:1000',
            'owner_first_name' => 'required|string|max:100',
            'owner_last_name' => 'required|string|max:100',
            'owner_email' => 'required|email:rfc|max:255',
            'owner_phone' => ['required', 'regex:/^[2-9]\d{9}$/'],
            // [TODO] required on the server too, once the existing tests send it (the form requires it)
            // Up to $100 million
            'amount_requested' => 'nullable|integer|min:1|max:100000000',
            'affiliate' => 'nullable|string|max:100',
        ], [
            'place_id.required' => 'Search for your business and pick it from the list.',
            'owner_phone.regex' => 'Enter a 10-digit US cell number.',
        ], [
            'establishment_type' => 'establishment type',
            'owner_first_name' => 'first name',
            'owner_last_name' => 'last name',
            'owner_email' => 'email',
            'owner_phone' => 'cell phone',
            'amount_requested' => 'amount requested',
        ]);

        $place = $this->places->details($input['place_id']);

        if (!$place) {
            throw ValidationException::withMessages(['business' => "We couldn't load this business from Google. Search for it again and pick it from the list."]);
        }

        if (!$this->places->accepted($place)) {
            throw ValidationException::withMessages(['business' => 'We can only accept restaurants, bars and cafés in the USA.']);
        }

        return [$input, $place];
    }

    private function toApplication(Request $request, Application $application)
    {
        return $request->expectsJson()
            ? response()->json(['redirect' => route('apply.show', $application)])
            : redirect()->route('apply.show', $application);
    }

    private function sendLink(Request $request, Application $application)
    {
        $sent = $this->applications->sendUploadLink($application);
        $days = (int) config('merchant-application.upload_link_days');

        return redirect()->route('apply.show', $application)->with(
            $sent ? 'success' : 'error',
            $sent
                ? "We emailed a secure upload link to {$application->owner_email}. It works for {$days} days."
                : 'Your application is saved, but the email could not be sent. Please try again.'
        );
    }

    private function remember(Request $request, Application $application): void
    {
        $ids = $request->session()->get(self::SESSION_KEY, []);

        if (!in_array($application->public_id, $ids, true)) {
            $request->session()->put(self::SESSION_KEY, array_slice([...$ids, $application->public_id], -10));
        }
    }

    private function hasAccess(Request $request, Application $application): bool
    {
        return in_array($application->public_id, $request->session()->get(self::SESSION_KEY, []), true);
    }

    private function authorizeAccess(Request $request, Application $application): void
    {
        abort_unless($this->hasAccess($request, $application), 403);
    }

    protected function authorizeDocuments(Request $request, Application $application): void
    {
        $this->authorizeAccess($request, $application);
    }

    protected function uploadedBy(): string
    {
        return 'applicant';
    }

    private function statusJson(Application $application): array
    {
        return [
            'status' => $application->status,
            'step' => $application->currentStep(),
            'signed' => $application->isSigned(),
            'sign_url' => $application->ghl_sign_url,
            'agreement_sent' => (bool) $application->ghl_document_id,
            'error' => $application->ghl_error ? "We couldn't prepare your agreement just now. Please try again." : null,
        ];
    }

    private function phoneDigits(?string $phone): string
    {
        $digits = preg_replace('/\D/', '', (string) $phone);

        return strlen($digits) === 11 && $digits[0] === '1' ? substr($digits, 1) : $digits;
    }
}
