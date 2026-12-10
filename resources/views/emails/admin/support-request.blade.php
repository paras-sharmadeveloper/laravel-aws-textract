{{-- To the DPS team (affiliate-portal.support_email) when an affiliate sends a support request. Reply-To is the affiliate. Sent by App\Support\AffiliatePortal\SupportTicketMailer --}}
Subject: Support request: {{ $ticket->category }} · {{ $affiliate?->name ?: $account->username }}

New support request from the Affiliate Portal.

Affiliate: {{ $affiliate?->name }}
Email: {{ $affiliate?->email ?: 'not on file' }}
@if ($affiliate?->phone)
Phone: {{ $affiliate->phone }}
@endif
Username: {{ $account->username }}

Category: {{ $ticket->category }}
@if ($ticket->deal)
Related deal: {{ $ticket->deal->business_name }} (#{{ $ticket->deal->id }})
@endif
@if ($ticket->attachment_name)
Screenshot: {{ $ticket->attachment_name }} (attached)
@endif
Ticket: #{{ $ticket->id }}

Message:
{{ $ticket->message }}
