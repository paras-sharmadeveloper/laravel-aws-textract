{{-- To the DPS team (affiliate-portal.support_email) when an affiliate sends a support request. Reply-To is the affiliate. Sent by App\Support\AffiliatePortal\SupportTicketMailer.
     Marks (Eyebrow, #, [button](link), boxes): see App\Support\EmailDesign --}}
Subject: Support request: {{ $ticket->category }} · {{ $affiliate?->name ?: $account->username }}
Eyebrow: SUPPORT REQUEST
Preview: {{ $ticket->category }} from {{ $affiliate?->name ?: $account->username }}. Reply to this email to answer them.

# {{ $ticket->category }} *· #{{ $ticket->id }}*

New support request from the Affiliate Portal. Reply to this email to answer the affiliate.

AFFILIATE
Name: {{ $affiliate?->name ?: '—' }}
Email: {{ $affiliate?->email ?: 'not on file' }}
@if ($affiliate?->phone)
Phone: {{ $affiliate->phone }}
@endif
Username: {{ $account->username }}

REQUEST
Category: {{ $ticket->category }}
@if ($ticket->deal)
Related deal: {{ $ticket->deal->business_name }} (#{{ $ticket->deal->id }})
@endif
@if ($ticket->attachment_name)
Screenshot: {{ $ticket->attachment_name }} (attached)
@endif
Ticket: #{{ $ticket->id }}

MESSAGE
{{ $ticket->message }}
