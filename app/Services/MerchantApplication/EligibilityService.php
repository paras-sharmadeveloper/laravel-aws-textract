<?php

namespace App\Services\MerchantApplication;

/**
 * The three Step 1 checks. Each returns ['ok' => bool, 'message' => string].
 * The page runs the first two as the applicant fills the form; the server runs all
 * three again on submit and never trusts the page's result.
 */
class EligibilityService
{
    public function __construct(private GhlService $ghl, private PipedriveApplication $pipedrive) {}

    public function rating(?float $rating): array
    {
        $min = (float) config('merchant-application.min_rating');

        if ($rating === null) {
            return ['ok' => false, 'message' => "We couldn't find a Google rating for this business. We need a {$this->stars($min)} Google rating or higher to continue."];
        }

        return $rating >= $min
            ? ['ok' => true, 'message' => "This establishment has a {$this->stars($rating)} Google rating."]
            : ['ok' => false, 'message' => "This establishment has a {$this->stars($rating)} Google rating. We need {$this->stars($min)} or higher to continue."];
    }

    public function type(?string $type): array
    {
        return in_array($type, config('merchant-application.eligible_types'), true)
            ? ['ok' => true, 'message' => 'Matches the businesses we fund.']
            : ['ok' => false, 'message' => "We don't fund catering-only businesses, ghost kitchens, food trucks or other types."];
    }

    /**
     * Blocks when the owner's GHL contact (by email or phone) has an open opportunity.
     * $ignoreContactId is a contact this same application created, which never blocks it.
     * Throws GhlException when GHL cannot be checked: the caller fails closed.
     */
    public function pipeline(string $email, string $phone, ?string $ignoreContactId = null): array
    {
        // With PandaDoc nothing goes to GHL: the owner is looked up in Pipedrive (open deal by email or phone)
        if (config('merchant-application.agreement_provider') === 'pandadoc') {
            return $this->pipedrive->ownerHasOpenDeal($email, $phone)
                ? ['ok' => false, 'message' => 'This business is already working with our sales team. Your account executive will follow up with you directly.']
                : ['ok' => true, 'message' => 'Not already working with our sales team.'];
        }

        $contacts = array_keys($this->ghl->findContacts($email, $phone));

        foreach ($contacts as $contactId) {
            if ($contactId !== $ignoreContactId && $this->ghl->hasOpenOpportunity($contactId)) {
                return ['ok' => false, 'message' => 'This business is already working with our sales team. Your account executive will follow up with you directly.'];
            }
        }

        return ['ok' => true, 'message' => 'Not already working with our sales team.'];
    }

    private function stars(float $value): string
    {
        return number_format($value, 1);
    }
}
