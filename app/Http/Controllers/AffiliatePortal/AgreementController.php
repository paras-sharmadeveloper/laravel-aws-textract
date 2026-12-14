<?php

namespace App\Http\Controllers\AffiliatePortal;

use App\Models\MerchantApplication\Application;
use App\Services\AffiliatePortal\DealAgreement;
use App\Services\MerchantApplication\ApplicationService;

/** "Send / Resend agreement" on My deals and My applications, for an agreement that did not go out. */
class AgreementController extends PortalController
{
    public function deal(int $deal, DealAgreement $agreements)
    {
        $deal = $this->findDeal($deal);
        $back = redirect()->route('portal.deals.index', ['deal' => $deal->id]);

        if (!$agreements->canSend($deal)) {
            return $back->with('error', 'This agreement was already sent, or DPS is handling it now.');
        }

        try {
            $agreements->send($deal);
        } catch (\Throwable $e) {
            report($e);
        }

        return $back->with(...$this->message($deal->agreement_status, (string) $deal->owner_email));
    }

    public function application(Application $application, ApplicationService $applications)
    {
        abort_unless((int) $application->affiliate_id === $this->affiliateId(), 404);
        $back = redirect()->route('portal.applications.index');

        if (!$application->agreementFailed()) {
            return $back->with('error', 'This agreement was already sent.');
        }

        $applications->prepareAgreement($application);

        return $back->with(...$this->message(match (true) {
            $application->agreementFailed() => 'failed',
            $application->agreement_provider === 'pandadoc' && !$application->ghl_sign_url && !$application->isSigned() => 'sending',
            default => 'sent',
        }, $application->owner_email));
    }

    private function message(?string $status, string $email): array
    {
        return match ($status) {
            'sent', 'signed' => ['success', "The agreement was emailed to {$email}."],
            'sending' => ['success', "The agreement is being prepared and will be emailed to {$email} in a few minutes."],
            default => ['error', 'The agreement could not be sent just now. Please try again in a few minutes, or contact your DPS rep.'],
        };
    }
}
