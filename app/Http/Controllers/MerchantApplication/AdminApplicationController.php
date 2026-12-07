<?php

namespace App\Http\Controllers\MerchantApplication;

use App\Http\Controllers\Controller;
use App\Models\Affiliate;
use App\Models\MerchantApplication\Application;
use App\Services\MerchantApplication\ApplicationService;
use App\Services\MerchantApplication\DocumentStorage;
use App\Support\UploadFields;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Admin portal: merchant applications that are not submitted yet (and the submitted ones),
 * so the team can follow up, resend the upload link, or upload for the merchant.
 */
class AdminApplicationController extends Controller
{
    public function __construct(private ApplicationService $applications, private DocumentStorage $storage) {}

    public function index(Request $request)
    {
        $status = (string) $request->query('status', '');
        $term = trim((string) $request->query('q'));

        // Full-name search: CONCAT on MySQL, || on SQLite (tests)
        $fullName = Application::query()->getConnection()->getDriverName() === 'sqlite'
            ? "owner_first_name || ' ' || owner_last_name"
            : "CONCAT(owner_first_name, ' ', owner_last_name)";
        $digits = preg_replace('/\D/', '', $term);

        $base = Application::query()
            ->when($request->filled('affiliate'), fn($q) => $q->where('affiliate_id', $request->integer('affiliate')))
            ->when($term !== '', fn($q) => $q->where(fn($q) => $q
                ->where('business_name', 'like', "%{$term}%")
                ->orWhere('owner_email', 'like', "%{$term}%")
                ->orWhereRaw("{$fullName} like ?", ["%{$term}%"])
                ->when(strlen($digits) >= 3, fn($q) => $q->orWhere('owner_phone', 'like', "%{$digits}%"))));

        $counts = (clone $base)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        $applications = (clone $base)
            ->with('affiliate:id,name')
            ->withCount('files')
            ->when($status === '', fn($q) => $q->where('status', '!=', 'complete'))
            ->when($status !== '' && $status !== 'all', fn($q) => $q->where('status', $status))
            ->latest('updated_at')
            ->paginate(25)
            ->withQueryString();

        return view('merchant-application.admin.index', [
            'applications' => $applications,
            'counts' => $counts,
            'affiliates' => Affiliate::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function show(Application $application)
    {
        return view('merchant-application.admin.show', [
            'application' => $application->load('files', 'affiliate', 'lead'),
        ]);
    }

    public function file(Application $application, int $file)
    {
        return redirect()->away($this->storage->temporaryUrl($application->files()->findOrFail($file)->s3_key));
    }

    public function sendLink(Application $application)
    {
        if (!$application->isSigned() || $application->isComplete()) {
            return back()->with('error', 'This application is not waiting for documents.');
        }

        return back()->with(...($this->applications->sendUploadLink($application)
            ? ['success', "A new secure upload link was emailed to {$application->owner_email}."]
            : ['error', 'The link could not be emailed. Check the email settings under Integrations.']));
    }

    /** Upload a document for the merchant (e.g. one they emailed to the team). */
    public function upload(Request $request, Application $application)
    {
        $data = $request->validate([
            'field' => ['required', Rule::in(array_keys(Application::DOCUMENTS))],
            'files' => 'required|array|max:20',
            'files.*' => 'file|max:' . (UploadFields::MAX_BYTES / 1024),
        ], ['files.*.max' => 'Each file must be 10MB or smaller.']);

        $allowed = UploadFields::FIELDS[$data['field']]['ext'];

        foreach ($request->file('files') as $file) {
            if (!in_array(UploadFields::extension($file->getClientOriginalName()), $allowed, true)) {
                return back()->with('error', "\"{$file->getClientOriginalName()}\" is not an accepted file type for this section.");
            }
        }

        foreach ($request->file('files') as $file) {
            $this->applications->addFile($application, $data['field'], $this->storage->put($application, $file), $file->getClientOriginalName(), 'admin');
        }

        return back()->with('success', count($data['files']) . ' file(s) added to ' . Application::DOCUMENTS[$data['field']]['label'] . '.');
    }

    public function destroyFile(Application $application, int $file)
    {
        $this->applications->removeFile($application->files()->findOrFail($file));

        return back()->with('success', 'File removed.');
    }

    public function newLocation(Request $request, Application $application)
    {
        $this->applications->setNewLocation($application, $request->boolean('new_location'));

        return back()->with('success', 'Saved.');
    }

    /** Submit for the merchant once every required document is in: creates the lead as usual. */
    public function submit(Application $application)
    {
        $this->applications->submit($application);

        return redirect()->route('admin.leads.show', $application->lead_id)
            ->with('success', "{$application->business_name} was submitted. It is now processing as a lead.");
    }
}
