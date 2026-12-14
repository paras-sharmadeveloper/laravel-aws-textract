{{--
    The merchant owner's secure upload link (/u/{token}). No login and no sidebar: the token only
    reaches this one deal. Same upload area as the affiliate's "Upload now" page. The owner can remove
    only files they uploaded, until they submit; there is no new-location switch here.
    No design was supplied for this page; it follows SubmitUpload.dc.html.
--}}
@php
    $submitted = $deal->stage !== 'referred' && !$deal->needsDocuments();
    $referrer = $deal->affiliate?->name;
@endphp
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Upload your documents · {{ $deal->business_name }} · DPS Payments</title>
    <link href="{{ asset('logo.jpeg') }}" rel="icon">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,400;0,500;0,600;1,400&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
    @include('partials.css', ['files' => ['global', 'portal', 'portal-submit']])
</head>

<body>
    <div class="portal">
        <main class="portal-main owner-main" id="main">
            <div class="owner-brand"><b>DPS</b><span>PAYMENTS</span></div>

            @if (session('success'))
                <div class="alert alert-success" role="status">{{ session('success') }}</div>
            @endif
            @if ($errors->any())
                <div class="alert alert-error" role="alert">{{ $errors->first() }}</div>
            @endif

            <div class="portal-head">
                <div>
                    <div class="portal-eyebrow">Secure upload · {{ $deal->business_name }}</div>
                    <h1>{{ $submitted ? 'Your documents are in' : 'Upload your documents' }}</h1>
                    <p class="portal-sub">
                        Hi {{ $deal->owner_first_name }}{{ $referrer ? ", {$referrer} referred you to DPS Payments for upfront funding." : '.' }}
                        @unless ($submitted)
                            Add each document below, then press Submit. Everything you upload is saved as you go, so you can come back to this link.
                        @endunless
                    </p>
                </div>
            </div>

            @if ($submitted)
                <section class="submit-section owner-done">
                    <span class="saved-icon" aria-hidden="true"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12l5 5L20 7"></path></svg></span>
                    <div>
                        <h2>Thank you</h2>
                        <p class="portal-muted">DPS is reviewing your documents. You can close this page.</p>
                        <ul class="owner-done-list">
                            @foreach ($deal->documents as $document)
                                <li>{{ $document->original_name }}</li>
                            @endforeach
                        </ul>
                    </div>
                </section>
            @else
                @include('affiliate-portal.deals.upload-panel', [
                    'forOwner' => true,
                    'filesUrl' => route('portal.owner.files.store', $token),
                    'submitUrl' => route('portal.owner.submit', $token),
                    'newLocationUrl' => null,
                    'removeRoute' => fn($document) => $document->uploaded_by === 'owner' ? route('portal.owner.files.destroy', [$token, $document->id]) : null,
                    'readyNote' => 'Everything is in. Press Submit to send your documents to DPS.',
                    'asideView' => 'affiliate-portal.owner.aside',
                ])
            @endif

            <span class="portal-muted owner-foot">© {{ date('Y') }} DPS Payments</span>
        </main>
    </div>

    @unless ($submitted)
        <script src="{{ asset('js/affiliate-portal/deal-upload.js') }}?v={{ filemtime(public_path('js/affiliate-portal/deal-upload.js')) }}"></script>
    @endunless
</body>

</html>
