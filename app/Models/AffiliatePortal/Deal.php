<?php

namespace App\Models\AffiliatePortal;

use App\Models\Affiliate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Deal extends Model
{
    use SoftDeletes;

    /** Kanban columns, in order. Labels and colors come from the design. */
    public const STAGES = [
        'referred' => ['label' => 'Referred', 'color' => '#9AA096'],
        'docs_in' => ['label' => 'Docs In', 'color' => '#6F8F7A'],
        'app_out' => ['label' => 'App Out', 'color' => '#7C8FA6'],
        'app_signed' => ['label' => 'App Signed', 'color' => '#5E7E9B'],
        'onboarding' => ['label' => 'Onboarding', 'color' => '#8A7BA8'],
        'funding_queue' => ['label' => 'Funding Queue', 'color' => '#A88A3F'],
        'funded' => ['label' => 'Funded', 'color' => '#BFA15A'],
        // Marked lost in Pipedrive (shown as "Does not qualify"); reopening it there moves the card back
        'lost' => ['label' => 'Does not qualify', 'color' => '#B4533A'],
    ];

    /** "What happens next" copy for each stage after Referred, from the design. */
    public const NEXT_STEPS = [
        'docs_in' => 'Docs are in. DPS is reviewing the file and will send the application within 24 hours.',
        'app_out' => 'The application was sent to the owner for e-signature. A nudge from you usually gets it signed the same day.',
        'app_signed' => 'Signed. DPS is submitting the merchant for approval and scheduling onboarding.',
        'onboarding' => 'Approved. Equipment is being configured and the install is being scheduled. No action needed from you.',
        'funding_queue' => 'Onboarding is complete. The deal is in the final funding queue, and funds go out next. No action needed from you.',
        'funded' => 'Funded. Your commission shows under Commissions. Ask the owner for three referrals.',
        'lost' => 'This deal does not qualify. If you think it still can, contact your DPS rep.',
    ];

    public const BUSINESS_TYPES = [
        'Full-service restaurant', 'Bar / Lounge', 'Nightclub', 'Quick service', 'Counter service (pizzeria, café)',
        'Catering only', 'Ghost kitchen', 'Food truck', 'Other',
    ];

    public const DOCUMENT_METHODS = ['now', 'link', 'later'];

    /** Days in one column before the card's age turns orange */
    public const LATE_AFTER_DAYS = 4;

    protected $table = 'portal_deals';

    protected $fillable = [
        'affiliate_id', 'source', 'business_name', 'address', 'place_id', 'business_type', 'google_types', 'google_rating',
        'locations', 'new_location', 'owner_first_name', 'owner_last_name', 'owner_phone', 'owner_email',
        'card_sales_50k', 'open_to_switch', 'notes', 'stage', 'stage_changed_at', 'waiting_on_affiliate',
        'documents_method', 'owner_link_token', 'owner_link_sent_at', 'owner_link_opened_at',
    ];

    protected $hidden = ['owner_link_token', 'agreement_sign_url'];

    protected function casts(): array
    {
        return [
            'google_types' => 'array',
            'google_rating' => 'float',
            'new_location' => 'boolean',
            'card_sales_50k' => 'boolean',
            'open_to_switch' => 'boolean',
            'waiting_on_affiliate' => 'boolean',
            'stage_changed_at' => 'datetime',
            'owner_link_sent_at' => 'datetime',
            'owner_link_opened_at' => 'datetime',
            'agreement_started_at' => 'datetime',
            'agreement_sent_at' => 'datetime',
            'agreement_signed_at' => 'datetime',
            'agreement_moved_at' => 'datetime',
        ];
    }

    public function affiliate()
    {
        return $this->belongsTo(Affiliate::class);
    }

    public function documents()
    {
        return $this->hasMany(DealDocument::class, 'portal_deal_id');
    }

    public function events()
    {
        return $this->hasMany(DealEvent::class, 'portal_deal_id')->orderBy('occurred_at')->orderBy('id');
    }

    /** The merchant application this deal came from, when the owner applied through the affiliate's link. */
    public function application()
    {
        return $this->hasOne(\App\Models\MerchantApplication\Application::class, 'pipedrive_deal_id', 'pipedrive_deal_id');
    }

    /** Where the deal came from, for the label in its panel: [label, css class]. */
    public function origin(): array
    {
        return match (true) {
            $this->source === 'portal' => ['Submitted by you', 'is-you'],
            $this->source === \App\Services\AffiliatePortal\LeadDeals::SOURCE, $this->lead_id !== null,
            $this->pipedrive_deal_id && $this->application => ['Via your link', 'is-link'],
            default => ['Added by DPS', 'is-dps'],
        };
    }

    /** Every portal query for deals goes through this, so an affiliate only sees their own. */
    public function scopeForAffiliate(Builder $query, int $affiliateId): Builder
    {
        return $query->where('affiliate_id', $affiliateId);
    }

    public function ownerName(): string
    {
        return trim("{$this->owner_first_name} {$this->owner_last_name}");
    }

    public function stageLabel(): string
    {
        return self::STAGES[$this->stage]['label'] ?? $this->stage;
    }

    public function stageIndex(): int
    {
        return (int) array_search($this->stage, array_keys(self::STAGES), true);
    }

    public function isFunded(): bool
    {
        return $this->stage === 'funded';
    }

    public function isLost(): bool
    {
        return $this->stage === 'lost';
    }

    /** Funded or lost: nothing more happens to it. */
    public function isClosed(): bool
    {
        return $this->isFunded() || $this->isLost();
    }

    /**
     * Required document slots: owner ID plus 3 bank and 3 processing statements,
     * or owner ID plus 1st Year Projections for a new location.
     */
    public function requiredSlots(): array
    {
        return $this->new_location
            ? ['owner_id' => 1, 'projections' => 1]
            : ['owner_id' => 1, 'bank' => 3, 'processing' => 3];
    }

    /** How many files count toward each required slot, capped at what is needed. */
    public function documentProgress(): array
    {
        $counts = $this->relationLoaded('documents')
            ? $this->documents->countBy('category')->all()
            : $this->documents()->selectRaw('category, count(*) as n')->groupBy('category')->pluck('n', 'category')->all();

        $progress = [];
        foreach ($this->requiredSlots() as $category => $need) {
            $progress[$category] = ['have' => min((int) ($counts[$category] ?? 0), $need), 'need' => $need];
        }

        return $progress;
    }

    public function requiredUploaded(): int
    {
        return array_sum(array_column($this->documentProgress(), 'have'));
    }

    public function requiredTotal(): int
    {
        return array_sum($this->requiredSlots());
    }

    public function hasAllRequiredDocuments(): bool
    {
        return $this->requiredUploaded() >= $this->requiredTotal();
    }

    /** Documents are still to come: Referred, or moved on only because the owner signed first. */
    public function needsDocuments(): bool
    {
        return ($this->stage === 'referred' || ($this->stage === 'app_signed' && $this->agreement_status === 'signed'))
            && !$this->hasAllRequiredDocuments();
    }

    /** Deals without their documents always wait on the affiliate. */
    public function isWaitingOnAffiliate(): bool
    {
        return !$this->isLost() && ($this->waiting_on_affiliate || $this->needsDocuments());
    }

    public function daysInStage(): int
    {
        return (int) ($this->stage_changed_at ?? $this->created_at)->diffInDays(now());
    }

    public function isLate(): bool
    {
        return !$this->isClosed() && $this->daysInStage() >= self::LATE_AFTER_DAYS;
    }

    public function nextStep(): string
    {
        if ($this->stage === 'docs_in' && in_array($this->agreement_status, ['sent', 'signed'], true)) {
            return $this->agreement_status === 'signed'
                ? 'Docs are in and the agreement is signed. DPS is reviewing the file.'
                : 'Docs are in and the agreement was emailed to the owner. A nudge from you usually gets it signed the same day.';
        }

        if ($this->stage !== 'referred' && !$this->needsDocuments()) {
            return self::NEXT_STEPS[$this->stage] ?? '';
        }

        $missing = collect($this->documentProgress())
            ->filter(fn($p) => $p['have'] < $p['need'])
            ->map(fn($p, $category) => ($p['need'] - $p['have']) . ' ' . DealDocument::slotNoun($category, $p['need'] - $p['have']))
            ->values();

        if ($missing->isEmpty()) {
            return 'All required documents are in. DPS moves the deal to Docs In once they are submitted.';
        }

        if ($this->requiredUploaded() === 0) {
            return $this->owner_link_sent_at
                ? 'No documents yet. We sent the owner a secure upload link. A quick call from you usually gets it done.'
                : 'No documents yet. Upload them, or send the owner a secure upload link.';
        }

        return 'Waiting on ' . $missing->join(', ', ' and ') . '. Upload them, or nudge the owner to finish from the link we sent.';
    }
}
