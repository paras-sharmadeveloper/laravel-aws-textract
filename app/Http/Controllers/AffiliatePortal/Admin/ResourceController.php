<?php

namespace App\Http\Controllers\AffiliatePortal\Admin;

use App\Http\Controllers\Controller;
use App\Models\AffiliatePortal\PortalResource;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Admin → Resources: add, edit and delete what every affiliate sees on the portal's Resources screen.
 */
class ResourceController extends Controller
{
    public function index()
    {
        return view('affiliate-portal.admin.resources.index', [
            'resources' => PortalResource::ordered()->get()->groupBy('section'),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $resource = new PortalResource();
        $this->fill($resource, $data, $request);
        $resource->save();

        return redirect()->route('admin.resources.index')->with('success', "“{$resource->title}” is added to the Resources screen.");
    }

    public function edit(PortalResource $resource)
    {
        return view('affiliate-portal.admin.resources.edit', compact('resource'));
    }

    public function update(Request $request, PortalResource $resource)
    {
        $data = $this->validated($request, $resource);
        $this->fill($resource, $data, $request);
        $resource->save();

        return redirect()->route('admin.resources.index')->with('success', "“{$resource->title}” is updated.");
    }

    public function destroy(PortalResource $resource)
    {
        $resource->deleteFile();
        $resource->delete();

        return redirect()->route('admin.resources.index')->with('success', "“{$resource->title}” is deleted.");
    }

    /** Admin preview of an uploaded file. */
    public function file(PortalResource $resource)
    {
        abort_unless($resource->type === 'file' && $resource->file_path, 404);

        return \Illuminate\Support\Facades\Storage::disk($resource->file_disk)->download($resource->file_path, $resource->file_name);
    }

    private function validated(Request $request, ?PortalResource $resource = null): array
    {
        $needsFile = $request->input('type') === 'file' && !($resource?->type === 'file' && $resource?->file_path);

        return $request->validate([
            'section' => ['required', Rule::in(array_keys(PortalResource::SECTIONS))],
            'type' => ['required', Rule::in(array_keys(PortalResource::TYPES))],
            'title' => 'required|string|max:255',
            'description' => 'nullable|string|max:500',
            'url' => ['nullable', 'required_if:type,link', 'url:http,https', 'max:2000'],
            'body' => 'nullable|required_if:type,text|string|max:20000',
            'file' => [$needsFile ? 'required' : 'nullable', 'file', 'mimes:' . implode(',', PortalResource::EXTENSIONS), 'max:' . PortalResource::MAX_KB],
            'sort_order' => 'nullable|integer|min:0|max:9999',
            'is_published' => 'boolean',
        ], [
            'url.required_if' => 'Add the link.',
            'body.required_if' => 'Add the text.',
            'file.required' => 'Choose a file to upload.',
            'file.mimes' => 'Use a ' . strtoupper(implode(', ', PortalResource::EXTENSIONS)) . ' file.',
            'file.max' => 'The file must be ' . (PortalResource::MAX_KB / 1024) . 'MB or smaller.',
        ]);
    }

    private function fill(PortalResource $resource, array $data, Request $request): void
    {
        $resource->fill([
            'section' => $data['section'],
            'type' => $data['type'],
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'url' => $data['type'] === 'link' ? $data['url'] : null,
            'body' => $data['type'] === 'text' ? $data['body'] : null,
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'is_published' => $request->boolean('is_published'),
        ]);

        // A new upload replaces the old file; leaving "file" drops it
        if ($data['type'] !== 'file' || $request->hasFile('file')) {
            $resource->deleteFile();
            $resource->fill(['file_disk' => null, 'file_path' => null, 'file_name' => null, 'file_size' => null]);
        }

        if ($data['type'] === 'file' && ($file = $request->file('file'))) {
            $disk = config('affiliate-portal.disk');
            $resource->fill([
                'file_disk' => $disk,
                'file_path' => $file->storeAs('affiliate-portal/resources', Str::uuid() . '.' . Str::lower($file->getClientOriginalExtension()), $disk),
                'file_name' => Str::limit($file->getClientOriginalName(), 250, ''),
                'file_size' => $file->getSize(),
            ]);
        }
    }
}
