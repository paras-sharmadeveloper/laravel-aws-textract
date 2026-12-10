<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Tells an affiliate that a lead from their link is in Pipedrive. Subject and body
 * come already filled from the template under Integrations → Email.
 */
class LeadSubmittedMail extends Mailable
{
    public function __construct(
        public string $subjectLine,
        public string $bodyText,
        public ?string $replyToAddress = null,
    ) {}

    /** Header label, heading and inbox preview set by the sender (the text's own marks win) */
    public array $designExtras = [];

    public function withDesign(array $extras): static
    {
        $this->designExtras = $extras;

        return $this;
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->subjectLine,
            replyTo: $this->replyToAddress ? [new Address($this->replyToAddress)] : [],
        );
    }

    public function content(): Content
    {
        // The client's email design; the text's marks (headings, boxes, buttons) are read by EmailDesign
        $design = \App\Support\EmailDesign::parse($this->bodyText);
        foreach ($this->designExtras as $key => $value) {
            $design[$key] ??= $value;
        }

        return new Content(
            view: 'emails.layout.html',
            text: 'emails.layout.text',
            with: ['design' => $design, 'plainText' => \App\Support\EmailDesign::text($design)],
        );
    }
}
