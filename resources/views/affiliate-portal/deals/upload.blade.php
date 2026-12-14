{{--
    Submit a deal, step 2 "Upload now" (design: SubmitUpload.dc.html). Each file is its own request
    to the server, so every file shows its own progress and error. Submit unlocks when every
    required document is in. Without JavaScript each section still uploads through a plain form.
--}}
@extends('affiliate-portal.layout', ['styles' => ['portal-submit']])

@section('title', 'Upload documents · ' . $deal->business_name)


@section('content')
    <div class="portal-head">
        <div>
            <div class="portal-eyebrow">Step 2 of 2 · Upload now</div>
            <h1>Upload documents</h1>
            <p class="portal-sub">{{ $deal->business_name }}</p>
        </div>
    </div>

    @include('affiliate-portal.deals.steps', ['step' => 2])

    @if ($errors->any())
        <div class="alert alert-error" role="alert">{{ $errors->first() }}</div>
    @endif

    @include('affiliate-portal.deals.upload-panel', [
        'filesUrl' => route('portal.deals.files.store', $deal),
        'submitUrl' => route('portal.deals.submit', $deal),
        'newLocationUrl' => route('portal.deals.new-location', $deal),
        'removeRoute' => fn($document) => route('portal.deals.files.destroy', [$deal, $document->id]),
        'readyNote' => $deal->stage === 'referred' ? 'Everything is in. Submit to move the deal to Docs In.' : 'Everything is in. Submit to send the documents to DPS.',
        'asideView' => 'affiliate-portal.deals.upload-missing',
    ])
@endsection

@push('scripts')
    <script src="{{ asset('js/affiliate-portal/deal-upload.js') }}?v={{ filemtime(public_path('js/affiliate-portal/deal-upload.js')) }}"></script>
@endpush
