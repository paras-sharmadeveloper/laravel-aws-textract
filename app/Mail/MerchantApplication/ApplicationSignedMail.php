<?php

namespace App\Mail\MerchantApplication;

use App\Mail\LeadSubmittedMail;
use Illuminate\Mail\Mailables\Attachment;

/** "Your agreement is signed", with the PDF copy attached. Same layout as the other plain emails. */
class ApplicationSignedMail extends LeadSubmittedMail
{
    public function __construct(string $subjectLine, string $bodyText, public string $pdf, public string $pdfName)
    {
        parent::__construct($subjectLine, $bodyText);
    }

    public function attachments(): array
    {
        return [Attachment::fromData(fn() => $this->pdf, $this->pdfName)->withMime('application/pdf')];
    }
}
