<?php

namespace App\Services\MerchantApplication;

use App\Models\MerchantApplication\Application;
use App\Support\UploadFields;
use Aws\S3\PostObjectV4;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Step 3 files go straight from the browser to S3, the same way the existing form does,
 * under incoming/apply/{application uuid}/. S3 itself enforces the key, type and 10MB limit.
 */
class DocumentStorage
{
    public function prefix(Application $application): string
    {
        return "incoming/apply/{$application->public_id}/";
    }

    /** A signed S3 form for one file: ['url', 'fields', 'key']. */
    public function presign(Application $application, string $fileName, string $type): array
    {
        $key = $this->prefix($application) . Str::uuid() . '.' . UploadFields::extension($fileName);
        $type = $type ?: 'application/octet-stream';
        $bucket = config('filesystems.disks.s3.bucket');

        $post = new PostObjectV4(
            Storage::disk('s3')->getClient(),
            $bucket,
            ['key' => $key, 'Content-Type' => $type],
            [
                ['bucket' => $bucket],
                ['eq', '$key', $key],
                ['eq', '$Content-Type', $type],
                ['content-length-range', 1, UploadFields::MAX_BYTES],
            ],
            '+30 minutes'
        );

        return ['url' => $post->getFormAttributes()['action'], 'fields' => $post->getFormInputs(), 'key' => $key];
    }

    /** Store a file uploaded through our own server (admin uploads). Returns its key. */
    public function put(Application $application, \Illuminate\Http\UploadedFile $file): string
    {
        return Storage::disk('s3')->putFileAs(
            rtrim($this->prefix($application), '/'),
            $file,
            Str::uuid() . '.' . UploadFields::extension($file->getClientOriginalName())
        );
    }

    public function temporaryUrl(string $key): string
    {
        return Storage::disk('s3')->temporaryUrl($key, now()->addMinutes(15));
    }

    /** Size in bytes of an uploaded object, or null when it is not there. */
    public function size(string $key): ?int
    {
        $disk = Storage::disk('s3');

        return $disk->exists($key) ? (int) $disk->size($key) : null;
    }

    public function delete(string $key): void
    {
        try {
            Storage::disk('s3')->delete($key);
        } catch (\Throwable) {
            // The record is gone either way; a stray object under incoming/ is harmless
        }
    }
}
