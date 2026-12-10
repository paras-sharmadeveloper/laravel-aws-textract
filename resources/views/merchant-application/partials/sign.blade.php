{{--
    Step 2 "Review and Sign". The agreement itself is signed in PandaDoc (or GHL, by config
    merchant-application.agreement_provider): this page opens the signing link and moves on by itself
    once the signature is reported (polling here, plus the 5-minute check / GHL webhook on the server).
--}}
@php
    $state = match (true) {
        (bool) $application->ghl_error => 'error',
        !$application->ghl_document_id => 'preparing',
        // PandaDoc: no "Open and sign" button, the owner signs from PandaDoc's email
        (bool) $application->ghl_sign_url && $application->agreement_provider !== 'pandadoc' => 'ready',
        default => 'emailed',
    };
    $tz = config('merchant-application.timezone');
    $later = 'Provided after signing';
    // Only the panel for the current state is visible, also without JavaScript
    $hide = fn(string $when) => in_array($state, explode(' ', $when), true) ? '' : 'hidden';
    // The agreement preview below is switched off for now (config merchant-application.agreement_preview)
    $preview = config('merchant-application.agreement_preview');
@endphp

<div class="shell app-card ma-card" id="signStep" data-state="{{ $state }}"
    data-status-url="{{ route('apply.status', $application) }}"
    data-retry-url="{{ route('apply.agreement', $application) }}"
    data-show-url="{{ route('apply.show', $application) }}"
    data-sign-button="{{ $application->agreement_provider === 'pandadoc' ? '0' : '1' }}">

    @include('merchant-application.partials.stepper', ['current' => 2])

    <div class="ma-step-head">
        <div class="step-title">
            <div><span class="step-num">02</span>
                <h3>Review &amp; sign</h3>
            </div>
        </div>
        <p class="ma-sub">{{ $preview ? 'Your details are filled in. Check them below, then sign the agreement.' : 'Your details are filled in. Sign the agreement to continue.' }}</p>
    </div>

    {{-- Status: preparing / error / ready / emailed. Updated by sign.js without a reload. --}}
    <div class="ma-sign-status" aria-live="polite">
        <div class="ma-sign-panel" data-when="preparing" {{ $hide('preparing') }}>
            <span class="ma-sign-spinner" aria-hidden="true"></span>
            <div>
                <strong>Preparing your agreement…</strong>
                <span>This usually takes a few seconds.</span>
            </div>
        </div>

        <div class="ma-sign-panel is-error" data-when="error" {{ $hide('error') }} role="alert">
            <div>
                <strong>We couldn't prepare your agreement just now.</strong>
                <span>Your details are saved. Please try again in a moment.</span>
            </div>
            <form method="POST" action="{{ route('apply.agreement', $application) }}" data-retry-form>
                @csrf
                <button type="submit" class="ma-btn-dark">Try again</button>
            </form>
        </div>

        @if ($application->agreement_provider !== 'pandadoc')
        <div class="ma-sign-panel is-ready" data-when="ready" {{ $hide('ready') }}>
            <div>
                <strong>Your agreement is ready to sign.</strong>
                <span>It opens in a new tab. We also emailed it to {{ $application->owner_email }}.</span>
            </div>
            <a href="{{ $application->ghl_sign_url ?: '#' }}" class="ma-btn-primary" target="_blank"
                rel="noopener noreferrer" data-sign-link>Open and sign the agreement ↗</a>
        </div>
        @endif

        <div class="ma-sign-panel is-ready" data-when="emailed" {{ $hide('emailed') }}>
            <div>
                <strong>We emailed your agreement to {{ $application->owner_email }}.</strong>
                <span>Open the email from DPS Payments and sign it there. Check your spam folder if you don't see it.</span>
            </div>
        </div>

        <div class="ma-sign-wait" data-when="ready emailed" {{ $hide('ready emailed') }}>
            <span class="ma-sign-spinner" aria-hidden="true"></span>
            <span>Waiting for your signature. This page moves on by itself once you've signed.</span>
            <button type="button" class="ma-link-btn" data-check-now>I've signed, check now</button>
        </div>
    </div>

    {{-- Preview of what the agreement is filled with --}}
    @if ($preview)
    <div class="ma-doc" aria-label="Agreement preview">
        <div class="ma-doc-bar">
            <span>Merchant Program Application and Agreement</span>
            <span>Version {{ config('merchant-application.agreement_version') }}</span>
        </div>
        <div class="ma-doc-page">
            <ul class="ma-doc-legend">
                <li><span class="ma-key is-filled"></span>Filled from your info</li>
                <li><span class="ma-key is-later"></span>Provided after signing</li>
            </ul>

            <h4>Setup information</h4>
            <dl class="ma-doc-grid">
                <div><dt>DPS Representative</dt><dd class="is-filled">{{ $application->affiliate?->name ?? 'DPS Payments' }}</dd></div>
                <div><dt>Date submitted</dt><dd class="is-filled">{{ $application->created_at->timezone($tz)->format('M j, Y') }}</dd></div>
            </dl>

            <h4>Funding request</h4>
            <dl class="ma-doc-grid">
                <div><dt>Amount requested</dt><dd class="is-later">{{ $later }}</dd></div>
                <div><dt>Use of funds</dt><dd class="is-later">{{ $later }}</dd></div>
            </dl>

            <h4>Business information</h4>
            <dl class="ma-doc-grid">
                <div><dt>Business legal (entity) name</dt><dd class="is-later">{{ $later }}</dd></div>
                <div><dt>DBA name</dt><dd class="is-filled">{{ $application->business_name }}</dd></div>
                <div><dt>Tax ID (EIN)</dt><dd class="is-later">{{ $later }}</dd></div>
                <div><dt>Establishment type</dt><dd class="is-filled">{{ $application->establishment_type }}</dd></div>
                <div class="is-wide"><dt>Business address</dt><dd class="is-filled">{{ $application->address }}</dd></div>
                <div><dt>Locations</dt><dd class="is-filled">{{ $application->locations }}</dd></div>
                <div><dt>Current POS system</dt><dd class="is-later">{{ $later }}</dd></div>
            </dl>

            <h4>Owner / guarantor information</h4>
            <dl class="ma-doc-grid">
                <div><dt>First name</dt><dd class="is-filled">{{ $application->owner_first_name }}</dd></div>
                <div><dt>Last name</dt><dd class="is-filled">{{ $application->owner_last_name }}</dd></div>
                <div><dt>Cell phone</dt><dd class="is-filled">{{ \App\Support\Phone::display($application->owner_phone) }}</dd></div>
                <div><dt>Email</dt><dd class="is-filled">{{ $application->owner_email }}</dd></div>
                <div><dt>Date of birth</dt><dd class="is-later">{{ $later }}</dd></div>
                <div><dt>SSN</dt><dd class="is-later">{{ $later }}</dd></div>
            </dl>

            <p class="ma-doc-note">Each owner who signs this Agreement personally guarantees the Merchant's obligations.
                The full terms, including the Program Fee, ACH authorization and Personal Guarantee, are in the agreement
                you sign.</p>
        </div>
    </div>
    @endif

    <div class="ma-actions">
        <a href="{{ route('apply.show', [$application, 'edit' => 1]) }}" class="ma-btn-ghost">← Change details</a>
        <p>Something wrong? Change it before you sign and we'll prepare a new agreement.</p>
    </div>
</div>
