<?php

namespace App\Http\Controllers\MerchantApplication;

use App\Http\Controllers\Controller;
use App\Http\Controllers\MerchantApplication\Concerns\DocumentEndpoints;
use App\Models\MerchantApplication\Application;
use App\Providers\AffiliatePortalServiceProvider;
use App\Services\MerchantApplication\ApplicationService;
use App\Services\MerchantApplication\DocumentStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Affiliate portal: the merchant applications that came in through the affiliate's link,
 * and uploading their documents on the merchant's behalf. An affiliate only ever sees
 * applications credited to them; any other one is a 404.
 */
class PortalApplicationController extends Controller
{
    use DocumentEndpoints;

    /** Affiliate-facing status labels: [label, badge] */
    public const STATUSES = [
        'step1_done' => ['Waiting for the owner to sign', 'waiting'],
        'signed' => ['Documents needed', 'action'],
        'documents_pending' => ['Documents needed', 'action'],
        'complete' => ['Submitted', 'done'],
    ];

    public function __construct(private ApplicationService $applications, private DocumentStorage $storage) {}

    public function index(Request $request)
    {
        $filter = (string) $request->query('show', '');

        $all = Application::where('affiliate_id', $this->affiliateId())->withCount('files')->with('files:id,merchant_application_id,field')->latest('updated_at')->get();

        $needsDocuments = fn(Application $a) => $a->isSigned() && !$a->isComplete();

        return view('merchant-application.portal.index', [
            'applications' => match ($filter) {
                'documents' => $all->filter($needsDocuments)->values(),
                'submitted' => $all->filter->isComplete()->values(),
                default => $all,
            },
            'stats' => [
                'total' => $all->count(),
                'documents' => $all->filter($needsDocuments)->count(),
                'signing' => $all->reject->isSigned()->count(),
                'submitted' => $all->filter->isComplete()->count(),
            ],
            'filter' => $filter,
        ]);
    }

    public function documents(Request $request, Application $application)
    {
        $this->authorizeDocuments($request, $application);

        if (!$application->isSigned() || $application->isComplete()) {
            return redirect()->route('portal.applications.index')->with('error', $application->isComplete()
                ? "{$application->business_name} is already submitted, so its documents can no longer change."
                : "{$application->business_name} opens for documents once the owner signs the agreement.");
        }

        return view('merchant-application.portal.documents', ['application' => $application->load('files')]);
    }

    /** Email the owner a fresh secure upload link (the older one stops working). */
    public function sendLink(Request $request, Application $application)
    {
        $this->authorizeDocuments($request, $application);

        if (!$application->isSigned() || $application->isComplete()) {
            return back()->with('error', 'This application is not waiting for documents.');
        }

        return back()->with(...($this->applications->sendUploadLink($application)
            ? ['success', "We emailed {$application->owner_email} a secure upload link. It works for " . config('merchant-application.upload_link_days') . ' days.']
            : ['error', 'The link could not be emailed just now. Please try again in a few minutes.']));
    }

    public function submit(Request $request, Application $application)
    {
        $this->authorizeDocuments($request, $application);
        $this->applications->submit($application);

        session()->flash('success', "{$application->business_name} was submitted. Our team takes it from here.");
        $url = route('portal.applications.index');

        return $request->expectsJson() ? response()->json(['redirect' => $url]) : redirect($url);
    }

    protected function authorizeDocuments(Request $request, Application $application): void
    {
        abort_unless((int) $application->affiliate_id === $this->affiliateId(), 404);
    }

    protected function uploadedBy(): string
    {
        return 'affiliate';
    }

    private function affiliateId(): int
    {
        return (int) Auth::guard(AffiliatePortalServiceProvider::GUARD)->user()->affiliate_id;
    }
}
