<?php

namespace App\Models\AffiliatePortal;

use Illuminate\Database\Eloquent\Model;

class DealDocument extends Model
{
    public const DOC_EXT = ['pdf', 'jpg', 'jpeg', 'png', 'heic', 'heif'];

    /** Upload slots: label, accepted extensions and the most files a deal keeps in each. */
    public const CATEGORIES = [
        'owner_id' => ['label' => 'Owner ID', 'ext' => self::DOC_EXT, 'max' => 2],
        'bank' => ['label' => 'Bank statements', 'ext' => self::DOC_EXT, 'max' => 12],
        'processing' => ['label' => 'Processing statements', 'ext' => self::DOC_EXT, 'max' => 12],
        'projections' => ['label' => '1st Year Projections', 'ext' => ['pdf', 'xlsx', 'xls', 'csv', 'jpg', 'jpeg', 'png', 'heic', 'heif'], 'max' => 2],
        'recommended' => ['label' => 'Recommended documents', 'ext' => self::DOC_EXT, 'max' => 30],
    ];

    protected $table = 'portal_deal_documents';

    protected $fillable = ['portal_deal_id', 'category', 'original_name', 'disk', 'path', 'size', 'mime', 'uploaded_by'];

    public function deal()
    {
        return $this->belongsTo(Deal::class, 'portal_deal_id');
    }

    public function label(): string
    {
        return self::CATEGORIES[$this->category]['label'] ?? $this->category;
    }

    public function sizeLabel(): string
    {
        return $this->size >= 1024 * 1024
            ? number_format($this->size / 1024 / 1024, 1) . ' MB'
            : max(1, (int) round($this->size / 1024)) . ' KB';
    }

    public static function slotNoun(string $category, int $count): string
    {
        $noun = match ($category) {
            'owner_id' => 'owner ID',
            'bank' => 'bank statement',
            'processing' => 'processing statement',
            'projections' => '1st Year Projections file',
            default => 'document',
        };

        return $count === 1 || $category === 'owner_id' ? $noun : $noun . 's';
    }
}
