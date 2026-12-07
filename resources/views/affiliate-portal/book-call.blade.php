{{--
    Book a call (design: BookCall.dc.html). The design's GHL slot picker is replaced by the
    Pipedrive Scheduler embed (client's choice): the affiliate books inside Pipedrive's calendar.
    The link comes from PIPEDRIVE_SCHEDULER_URL and is only embedded when it is an https
    pipedrive.com address. Without it the page points to the rep's email and phone instead.
--}}
@extends('affiliate-portal.layout', ['styles' => ['portal-call']])

@section('title', 'Book a call')

@php
    $rep = config('affiliate-portal.rep');
    // Until the real rep is set the name is a placeholder like "[Rep Name]"
    $placeholder = str_contains((string) $rep['name'], '[');
    $repFirst = $placeholder ? 'us' : (strtok((string) $rep['name'], ' ') ?: 'us');
    $repInitials = collect(preg_split('/\s+/', trim(preg_replace('/[^A-Za-z\s]/', '', (string) $rep['name']))))
        ->filter()->take(2)->map(fn($w) => strtoupper($w[0]))->join('');
    $url = (string) config('affiliate-portal.scheduler_url');
    $host = strtolower((string) parse_url($url, PHP_URL_HOST));
    $scheduler = str_starts_with($url, 'https://') && str_ends_with($host, '.pipedrive.com') ? $url : null;
@endphp

@section('content')
    <div class="portal-head">
        <div>
            <div class="portal-eyebrow">Help</div>
            <h1>Book a call</h1>
        </div>
    </div>

    <section class="call-rep" aria-labelledby="repName">
        <span class="call-avatar" aria-hidden="true">{{ $placeholder || !$repInitials ? 'DPS' : $repInitials }}</span>
        <div class="call-rep-text">
            <span class="call-kicker">YOUR DPS ACCOUNT EXECUTIVE</span>
            <strong id="repName">{{ $rep['name'] }}</strong>
            <span>Pick a time below, or reach out directly. We reply the same business day.</span>
        </div>
        <div class="call-rep-actions">
            <a href="mailto:{{ $rep['email'] }}" class="call-btn is-light">Email {{ $repFirst }}</a>
            <a href="tel:{{ preg_replace('/[^\d+]/', '', (string) $rep['phone']) }}" class="call-btn">{{ $rep['phone'] }}</a>
        </div>
    </section>

    <section class="call-card" aria-labelledby="pickTitle">
        <div class="call-card-head">
            <h2 id="pickTitle">Pick a time</h2>
            @if ($scheduler)
                <p>Choose a time in the calendar below. <a href="{{ $scheduler }}" target="_blank" rel="noopener" class="portal-inline-link">Open it in a new tab</a> if it does not load.</p>
            @endif
        </div>

        @if ($scheduler)
            {{-- The loader sits behind the iframe, so it shows until the calendar paints even without JavaScript --}}
            <div class="call-embed" id="callEmbed" aria-busy="true">
                <div class="call-loading" role="status">
                    <span class="call-spinner" aria-hidden="true"></span>
                    <span>Loading the calendar…</span>
                </div>
                <iframe src="{{ $scheduler }}" title="Book a call with DPS Payments (Pipedrive Scheduler)" loading="lazy"
                    referrerpolicy="strict-origin-when-cross-origin" allowfullscreen></iframe>
            </div>
        @else
            <p class="call-empty">Online booking is not set up yet. Email {{ $repFirst }} at
                <a href="mailto:{{ $rep['email'] }}" class="portal-inline-link">{{ $rep['email'] }}</a> or call
                <a href="tel:{{ preg_replace('/[^\d+]/', '', (string) $rep['phone']) }}" class="portal-inline-link">{{ $rep['phone'] }}</a> to set up a time.</p>
        @endif
    </section>
@endsection

@push('scripts')
    <script>
        (function() {
            const embed = document.getElementById('callEmbed');
            if (!embed) return;
            embed.querySelector('iframe').addEventListener('load', function() {
                embed.setAttribute('aria-busy', 'false');
                embed.classList.add('is-loaded');
            });
        })();
    </script>
@endpush
