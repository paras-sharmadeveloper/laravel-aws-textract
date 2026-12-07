<?php

namespace App\Http\Controllers\MerchantApplication\Concerns;

use App\Models\MerchantApplication\Application;
use App\Models\MerchantApplication\ApplicationFile;
use App\Support\UploadFields;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The Step 3 upload endpoints (new location, presign, record, remove), shared by the
 * applicant's page and the affiliate portal. The using class decides who may use them
 * and is expected to have $applications (ApplicationService) and $storage (DocumentStorage).
 */
trait DocumentEndpoints
{
    /** Abort unless the current visitor may change this application's documents. */
    abstract protected function authorizeDocuments(Request $request, Application $application): void;

    /** Who the recorded files are marked as uploaded by: applicant, affiliate or admin. */
    abstract protected function uploadedBy(): string;

    public function newLocation(Request $request, Application $application)
    {
        $this->authorizeDocuments($request, $application);
        $data = $request->validate(['new_location' => 'required|boolean']);
        $this->applications->setNewLocation($application, (bool) $data['new_location']);

        return response()->json(['progress' => $this->progress($application)]);
    }

    /** A signed S3 form for one file. */
    public function presign(Request $request, Application $application)
    {
        $this->authorizeDocuments($request, $application);

        $data = $request->validate([
            'field' => ['required', Rule::in(array_keys(Application::DOCUMENTS))],
            'name' => 'required|string|max:255',
            'size' => 'required|integer|min:1|max:' . UploadFields::MAX_BYTES,
            'type' => 'nullable|string|max:150',
        ], ['size.max' => 'Too large · max 10MB']);

        if (!in_array(UploadFields::extension($data['name']), UploadFields::FIELDS[$data['field']]['ext'], true)) {
            throw ValidationException::withMessages(['name' => 'This file type is not accepted here.']);
        }

        if (!$application->isSigned() || $application->isComplete()) {
            throw ValidationException::withMessages(['documents' => 'Documents cannot be added to this application.']);
        }

        return response()->json($this->storage->presign($application, $data['name'], (string) ($data['type'] ?? '')));
    }

    /** Record a file after the browser finished uploading it to S3. */
    public function storeFile(Request $request, Application $application)
    {
        $this->authorizeDocuments($request, $application);

        $data = $request->validate([
            'field' => ['required', Rule::in(array_keys(Application::DOCUMENTS))],
            'key' => 'required|string|max:255',
            'name' => 'required|string|max:255',
        ]);

        $file = $this->applications->addFile($application, $data['field'], $data['key'], $data['name'], $this->uploadedBy());

        return response()->json(['file' => $this->fileJson($file), 'progress' => $this->progress($application)], 201);
    }

    public function destroyFile(Request $request, Application $application, int $file)
    {
        $this->authorizeDocuments($request, $application);
        $this->applications->removeFile($application->files()->findOrFail($file));

        return response()->json(['progress' => $this->progress($application)]);
    }

    protected function progress(Application $application): array
    {
        $application->load('files');

        return [
            'sections' => $application->documentProgress(),
            'complete' => $application->hasRequiredDocuments(),
        ];
    }

    protected function fileJson(ApplicationFile $file): array
    {
        return ['id' => $file->id, 'field' => $file->field, 'name' => $file->original_name, 'size' => $file->sizeLabel()];
    }
}
