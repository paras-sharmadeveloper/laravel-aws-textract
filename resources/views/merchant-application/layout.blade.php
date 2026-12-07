{{-- Merchant application pages: header, hero and footer shared by all 3 steps. --}}
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <title>@yield('title', 'DPS Merchant Application')</title>
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="{{ asset('logo.jpeg') }}" rel="icon">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,400;0,500;0,600;1,400;1,500&family=Inter:wght@400;500;600&display=swap"
        rel="stylesheet">
    @include('partials.css', ['files' => ['global', 'upload', 'merchant-application']])
    <meta name="robots" content="noindex">
    <meta name="referrer" content="same-origin">
</head>

<body>

    @php
        $contactHref = $affiliate?->email
            ? 'mailto:' . $affiliate->email
            : ($affiliate?->phone
                ? 'tel:' . \App\Support\Phone::tel($affiliate->phone)
                : ($affiliate ? null : 'mailto:info@dpspayments.com'));
    @endphp

    <header class="site-header">
        <div class="brand-wrap">
            <a href="{{ $affiliate ? url($affiliate->slug) : url('/') }}" class="brand"
                aria-label="DPS Payments">
                <img src="{{ asset('images/dps-payments-logo.png') }}" alt="DPS Payments" class="brand-logo">
            </a>
            <div class="v-rule"></div>
            <div class="secure">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#3D8B4F"
                    stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <rect x="4" y="11" width="16" height="10" rx="2"></rect>
                    <path d="M8 11V7a4 4 0 0 1 8 0v4"></path>
                </svg>
                <span>Secure application</span>
            </div>
        </div>
        @if ($contactHref)
            <div class="header-contact">
                <span>Questions?</span>
                <a href="{{ $contactHref }}" class="pill-btn">Contact {{ $affiliate?->name ?? 'us' }}</a>
            </div>
        @endif
    </header>

    <section class="hero">
        @if ($affiliate)
            <div class="referral">
                <div class="referral-avatar">{{ $affiliate->initials() }}</div>
                <span>Referred by <strong>{{ $affiliate->name }}</strong></span>
            </div>
            @if ($affiliate->email || $affiliate->phone)
                <div class="referral-contact">
                    @if ($affiliate->email)
                        <a href="mailto:{{ $affiliate->email }}">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <rect x="3" y="5" width="18" height="14" rx="2"></rect>
                                <path d="M3 7l9 6 9-6"></path>
                            </svg>{{ $affiliate->email }}
                        </a>
                    @endif
                    @if ($affiliate->phone)
                        <a href="tel:{{ \App\Support\Phone::tel($affiliate->phone) }}">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path
                                    d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2">
                                </path>
                            </svg>{{ \App\Support\Phone::display($affiliate->phone) }}
                        </a>
                    @endif
                </div>
            @endif
        @endif
        <div class="eyebrow">APPLICATION · ABOUT 5 MINUTES</div>
        <h1>See your number in <em>1–2 business days.</em></h1>
        <p>Apply, sign and upload in about 5 minutes. No cost to apply, and you'll hear from us the same day.</p>
        <div class="perks">
            @foreach (['No interest, ever', 'No monthly payments', 'Not a loan — not debt'] as $perk)
                <div>
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#C9AD62"
                        stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M5 12l5 5L20 7"></path>
                    </svg>{{ $perk }}
                </div>
            @endforeach
        </div>
    </section>

    <section class="form-section ma" id="apply">
        <div class="section-head">
            <div class="eyebrow">THREE STEPS · ABOUT 5 MINUTES</div>
            <h2>Your application.</h2>
        </div>

        @if (session('success') || session('error'))
            <div class="shell" id="flash">
                <div class="alert {{ session('success') ? 'alert-success' : 'alert-error' }}" role="{{ session('success') ? 'status' : 'alert' }}">
                    <span>{{ session('success') ?? session('error') }}</span>
                </div>
            </div>
        @endif

        @yield('content')
    </section>

    <footer class="site-footer">
        <div class="footer-top">
            <div class="footer-brand">
                <img src="{{ asset('images/dps-payments-logo.png') }}" alt="DPS Payments" class="footer-logo">
            </div>
            @php
                // Affiliate traffic shows only the affiliate's own details; the company
                // phone and email are used only when there is no affiliate.
                $footerPhone = $affiliate ? $affiliate->phone : \App\Support\Phone::COMPANY;
                $footerEmail = $affiliate ? $affiliate->email : 'info@dpspayments.com';
            @endphp
            @if ($footerPhone || $footerEmail)
                <div class="footer-contact">
                    @if ($footerPhone)
                        <a href="tel:{{ \App\Support\Phone::tel($footerPhone) }}">{{ \App\Support\Phone::display($footerPhone) }}</a>
                    @endif
                    @if ($footerPhone && $footerEmail)
                        ·
                    @endif
                    @if ($footerEmail)
                        <a href="mailto:{{ $footerEmail }}">{{ $footerEmail }}</a>
                    @endif
                </div>
            @endif
        </div>
        <p>DPS Payments is a capital advisory and funding facilitation firm. Amounts, pricing, approval, and timing are
            determined by the provider in its sole discretion and are not guaranteed. Your documents are encrypted and
            used only to review your application.</p>
        <div class="copy">© {{ date('Y') }} DPS Payments. All rights reserved.</div>
    </footer>

    @stack('scripts')
</body>

</html>
