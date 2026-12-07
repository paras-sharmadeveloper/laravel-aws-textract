<?php

namespace App\Models\AffiliatePortal;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * A resource on the portal's Resources screen, managed under Admin → Resources.
 */
class PortalResource extends Model
{
    /** Sections of the Resources screen, in display order (from the design). */
    public const SECTIONS = ['introduce' => 'Introduce DPS', 'deals' => 'Submit better deals', 'program' => 'Program'];

    public const TYPES = ['file' => 'Document or form (upload)', 'link' => 'Link', 'text' => 'Text'];

    /** Upload limits for resource files. */
    public const EXTENSIONS = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'csv', 'txt', 'png', 'jpg', 'jpeg', 'webp'];

    public const MAX_KB = 20480;

    protected $fillable = [
        'section', 'type', 'title', 'description', 'url', 'body',
        'file_disk', 'file_path', 'file_name', 'file_size', 'sort_order', 'is_published',
    ];

    protected $casts = ['is_published' => 'boolean', 'file_size' => 'integer', 'sort_order' => 'integer'];

    public function scopePublished($query)
    {
        return $query->where('is_published', true);
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }

    public function sectionLabel(): string
    {
        return self::SECTIONS[$this->section] ?? $this->section;
    }

    public function sizeLabel(): string
    {
        $bytes = (int) $this->file_size;

        return $bytes >= 1048576 ? number_format($bytes / 1048576, 1) . ' MB' : max(1, (int) round($bytes / 1024)) . ' KB';
    }

    public function extension(): string
    {
        return strtoupper(pathinfo((string) $this->file_name, PATHINFO_EXTENSION));
    }

    public function deleteFile(): void
    {
        if ($this->file_path) {
            Storage::disk($this->file_disk)->delete($this->file_path);
        }
    }
}
