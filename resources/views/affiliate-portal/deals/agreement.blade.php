{{-- The deal panel's agreement box: where it is, and "Send / Resend agreement" when it did not go out. Needs $deal, $tz. --}}
@php
    $canSend = app(\App\Services\AffiliatePortal\DealAgreement::class)->canSend($deal);
    $day = fn($at) => $at?->timezone($tz)->format('M j, g:i A');
    [$label, $badge, $text] = match ($deal->agreement_status) {
        'sending' => ['Sending', 'waiting', "Being emailed to {$deal->owner_email}."],
        'sent' => ['Sent', 'waiting', "Emailed to {$deal->agreement_email} on {$day($deal->agreement_sent_at)}. Waiting for the owner to sign."],
        'signed' => ['Signed', 'done', "Signed on {$day($deal->agreement_signed_at)}."],
        'failed' => ['Not sent', 'action', 'The agreement did not go out.'],
        default => ['Not sent', 'action', 'No agreement was sent for this deal yet.'],
    };
    if ($canSend && $deal->agreement_status === 'sent') {
        $text .= " The owner's email is now {$deal->owner_email}.";
    } elseif ($deal->agreement_status === 'failed' && str_starts_with((string) $deal->agreement_error, 'The ')) {
        $text = $deal->agreement_error;
    }
@endphp
@if ($deal->agreement_status || $canSend)
    <div class="deal-box">
        <div class="deal-box-head"><span>AGREEMENT</span><span class="portal-badge portal-badge-{{ $badge }}">{{ $label }}</span></div>
        <span class="portal-muted">{{ $text }}</span>
        @if ($canSend)
            <div class="deal-actions">
                <form method="POST" action="{{ route('portal.deals.agreement', $deal) }}">
                    @csrf
                    <button type="submit" class="portal-btn">{{ $deal->agreement_status ? 'Resend agreement' : 'Send agreement' }}</button>
                </form>
            </div>
        @endif
    </div>
@endif
