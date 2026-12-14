<?php

namespace App\Models\MerchantApplication;

use App\Models\Affiliate;
use App\Models\Lead;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * One merchant application, saved after each of its 3 steps.
 */
class Application extends Model
{
    protected $table = 'merchant_applications';

    public const STATUSES = [
        'step1_done' => 'Business saved',
        'signed' => 'Signed',
        'documents_pending' => 'Documents pending',
        'complete' => 'Complete',
    ];

    /**
     * Step 3 document sections, as in the design, mapped to the existing upload fields
     * (App\Support\UploadFields) so the existing OCR → Pipedrive pipeline takes them as-is.
     * "min" is how many files a required section needs.
     */
    public const DOCUMENTS = [
        'driving_license' => ['label' => 'Owner ID', 'hint' => "Driver's license, front and back (each owner)", 'min' => 1],
        'statement_bank' => ['label' => 'Bank statements', 'hint' => 'Last 3 months · one file per month', 'min' => 3],
        'statement_ccp' => ['label' => 'Processing statements', 'hint' => 'Last 3 months from your current processor · one file per month', 'min' => 3],
        'projections' => ['label' => '1st Year Projections', 'hint' => 'New location with no statement history yet', 'min' => 1],
        'bank_doc' => ['label' => 'Voided check', 'hint' => 'Voided check or bank letter', 'min' => 0],
        'tax_doc' => ['label' => 'Tax ID', 'hint' => 'Business certificate or EIN letter', 'min' => 0],
        'pictures' => ['label' => 'Current POS', 'hint' => 'Pictures of your current POS system', 'min' => 0],
        'other_doc' => ['label' => 'Anything else', 'hint' => 'Other supporting documents', 'min' => 0],
    ];

    protected $fillable = [
        'public_id', 'affiliate_id', 'status', 'place_id', 'business_name', 'address', 'street', 'city', 'state',
        'postal_code', 'latitude', 'longitude', 'google_rating', 'google_types', 'google_type_label',
        'establishment_type', 'locations', 'new_location', 'owner_first_name', 'owner_last_name', 'owner_email',
        'owner_phone', 'ghl_contact_id', 'ghl_contact_created', 'ghl_document_id', 'ghl_sign_url',
        'agreement_sent_at', 'agreement_checked_at', 'signed_at', 'ghl_error', 'documents_method',
        'upload_token', 'upload_token_expires_at', 'upload_link_sent_at', 'lead_id', 'submitted_at',
        'agreement_provider', 'upload_token_encrypted', 'amount_requested',
    ];

    protected $hidden = ['upload_token', 'upload_token_encrypted'];

    protected function casts(): array
    {
        return [
            'google_types' => 'array',
            'amount_requested' => 'integer',
            'upload_token_encrypted' => 'encrypted',
            'google_rating' => 'float',
            'new_location' => 'boolean',
            'ghl_contact_created' => 'boolean',
            'agreement_sent_at' => 'datetime',
            'agreement_checked_at' => 'datetime',
            'signed_at' => 'datetime',
            'upload_token_expires_at' => 'datetime',
            'upload_link_sent_at' => 'datetime',
            'submitted_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(fn(self $app) => $app->public_id ??= (string) Str::uuid());
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function affiliate()
    {
        return $this->belongsTo(Affiliate::class);
    }

    public function lead()
    {
        return $this->belongsTo(Lead::class);
    }

    public function files()
    {
        return $this->hasMany(ApplicationFile::class, 'merchant_application_id');
    }

    /** How the admin list labels each status, with the existing admin badge colour. */
    public const ADMIN_STATUSES = [
        'step1_done' => ['Waiting to sign', 'pending'],
        'signed' => ['Signed, no documents', 'processing'],
        'documents_pending' => ['Link sent', 'pending'],
        'complete' => ['Submitted', 'completed'],
    ];

    public function adminStatus(): array
    {
        return self::ADMIN_STATUSES[$this->status] ?? [$this->status, 'inactive'];
    }

    public function ownerName(): string
    {
        return trim("{$this->owner_first_name} {$this->owner_last_name}");
    }

    public function isSigned(): bool
    {
        return $this->signed_at !== null;
    }

    /** The agreement did not go out: it could not be made, or PandaDoc / GHL refused it. */
    public function agreementFailed(): bool
    {
        return !$this->isSigned() && ($this->ghl_error !== null || !$this->ghl_document_id);
    }

    public function isComplete(): bool
    {
        return $this->status === 'complete';
    }

    /** Which step the applicant is on: 2 until signed, then 3, then done. */
    public function currentStep(): int|string
    {
        return match (true) {
            $this->isComplete() => 'done',
            $this->isSigned() => 3,
            default => 2,
        };
    }

    /** Required sections with their minimum file count. New locations swap statements for projections. */
    public function requiredDocuments(): array
    {
        $fields = $this->new_location
            ? ['driving_license', 'projections']
            : ['driving_license', 'statement_bank', 'statement_ccp'];

        return collect($fields)->mapWithKeys(fn($f) => [$f => self::DOCUMENTS[$f]['min']])->all();
    }

    /** [field => ['label', 'uploaded', 'needed', 'done']] for the required sections. */
    public function documentProgress(): array
    {
        $counts = $this->files->countBy('field');

        return collect($this->requiredDocuments())->map(fn($needed, $field) => [
            'label' => self::DOCUMENTS[$field]['label'],
            'uploaded' => min($counts[$field] ?? 0, $needed),
            'needed' => $needed,
            'done' => ($counts[$field] ?? 0) >= $needed,
        ])->all();
    }

    public function hasRequiredDocuments(): bool
    {
        return collect($this->documentProgress())->every('done');
    }
}
