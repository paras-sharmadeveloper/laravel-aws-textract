{{-- Affiliate's upload page: send the owner a link for what is still missing --}}
<div class="missing-box">
    <strong>Missing a few?</strong>
    <span>Send the owner a secure link for the missing files.</span>
    <form method="POST" action="{{ route('portal.deals.resend', $deal) }}">
        @csrf
        <button type="submit" class="link-btn">Email the owner a link for the rest</button>
    </form>
    @if ($deal->owner_link_sent_at)
        <span class="portal-muted">Last sent {{ $deal->owner_link_sent_at->timezone(config('merchant-application.timezone'))->format('M j') }}{{ $deal->owner_link_opened_at ? ' · opened' : ' · not opened yet' }}</span>
    @endif
</div>
