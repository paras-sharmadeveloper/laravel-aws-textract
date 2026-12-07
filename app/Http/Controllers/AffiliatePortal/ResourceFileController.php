<?php

namespace App\Http\Controllers\AffiliatePortal;

use App\Models\AffiliatePortal\PortalResource;
use Illuminate\Support\Facades\Storage;

/**
 * Opening a resource the admin published: a text page, or a file download.
 */
class ResourceFileController extends PortalController
{
    public function show(PortalResource $resource)
    {
        abort_unless($resource->is_published && $resource->type === 'text', 404);

        return view('affiliate-portal.resource', ['account' => $this->account(), 'resource' => $resource]);
    }

    public function file(PortalResource $resource)
    {
        abort_unless($resource->is_published && $resource->type === 'file' && $resource->file_path, 404);

        return Storage::disk($resource->file_disk)->download($resource->file_path, $resource->file_name);
    }
}
