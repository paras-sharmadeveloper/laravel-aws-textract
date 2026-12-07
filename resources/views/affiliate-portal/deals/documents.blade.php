{{--
    Submit a deal, step 2 (design: SubmitDocs.dc.html): how the documents come in.
    Upload now → the Required upload area right here; send the owner a link → emailed now;
    later → back to the board. The parts below the choice switch with CSS (:has).
--}}
@extends('affiliate-portal.layout', ['styles' => ['portal-submit']])

@section('title', 'Documents · ' . $deal->business_name)

@php
    $deal->loadMissing('documents');
    $method = old('method', $deal->documents_method ?: 'now');
    $phone = old('owner_phone', $deal->owner_phone);
    $phone = strlen((string) $phone) === 10 ? '(' . substr($phone, 0, 3) . ') ' . substr($phone, 3, 3) . '-' . substr($phone, 6) : $phone;
    $options = [
        'now' => ['Upload them now', 'You already have the files. Drop them in and the deal moves to Docs In once they are submitted.', 'FASTEST'],
        'link' => ['Send the owner a secure link', 'We email the owner an upload link. You see when they open it and what is still missing.', null],
        'later' => ["I'll upload later", 'The deal stays in Referred and shows as Waiting on you until the documents are in.', null],
    ];
    $required = $deal->new_location ? "the owner's ID plus their 1st Year Projections" : "the owner's ID plus 3 months of bank and processing statements";
@endphp

@section('content')
    <div class="portal-head">
        <div>
            <div class="portal-eyebrow">Step 2 of 2</div>
            <h1>Documents</h1>
        </div>
    </div>

    @include('affiliate-portal.deals.steps', ['step' => 2])

    <div class="saved-banner" role="status">
        <span class="saved-icon" aria-hidden="true"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12l5 5L20 7"></path></svg></span>
        <span><strong>{{ $deal->business_name }} is saved and credited to you.</strong> It's in {{ $deal->stageLabel() }} on your board until the documents are in.</span>
    </div>

    @if ($errors->any())
        <div class="alert alert-error" role="alert">{{ $errors->first() }}</div>
    @endif

    <div class="deal-method">
    <form method="POST" action="{{ route('portal.deals.method', $deal) }}" class="submit-form" id="methodForm">
        @csrf
        <fieldset class="submit-section">
            <legend class="submit-section-head">
                <h2>How should we get the documents?</h2>
                <p>Most affiliates already have them. We need {{ $required }}.</p>
            </legend>
            <div class="method-grid">
                @foreach ($options as $value => [$title, $text, $tag])
                    <label class="method-card">
                        <input type="radio" name="method" value="{{ $value }}" @checked($method === $value)>
                        <span class="method-top"><span class="radio" aria-hidden="true"></span>@if ($tag)<span class="method-tag">{{ $tag }}</span>@endif</span>
                        <span class="method-title">{{ $title }}</span>
                        <span class="method-text">{{ $text }}</span>
                    </label>
                @endforeach
            </div>
        </fieldset>

        <section class="submit-section" data-when="link">
            <div class="submit-section-head">
                <h2>What the owner receives</h2>
                <p>Emailed the moment you click Send.</p>
            </div>
            <div class="link-grid">
                <div class="link-fields">
                    <div class="submit-field">
                        <label for="linkEmail">Send to email</label>
                        <input id="linkEmail" name="owner_email" type="email" class="portal-input" value="{{ old('owner_email', $deal->owner_email) }}" placeholder="owner@business.com"
                            @error('owner_email') aria-invalid="true" aria-describedby="linkEmailError" @enderror>
                        @error('owner_email')<div class="portal-error" id="linkEmailError">{{ $message }}</div>@enderror
                    </div>
                    <div class="submit-field">
                        <label for="linkPhone">Owner's cell</label>
                        <input id="linkPhone" name="owner_phone" type="tel" class="portal-input" value="{{ $phone }}" placeholder="(555) 000-0000"
                            @error('owner_phone') aria-invalid="true" aria-describedby="linkPhoneError" @enderror>
                        @error('owner_phone')<div class="portal-error" id="linkPhoneError">{{ $message }}</div>@enderror
                    </div>
                    <span class="portal-muted">Pre-filled from step 1. Saved on the deal; text messages are coming soon.</span>
                </div>
                <div class="message-preview">
                    <span>EMAIL PREVIEW</span>
                    <div>Hi {{ $deal->owner_first_name }}, {{ $account->affiliate->name }} referred you to DPS Payments for upfront funding. Upload your
                        documents here (about 2 minutes): <u>{{ preg_replace('#^https?://#', '', url('u')) }}/[secure-link]</u></div>
                </div>
            </div>
        </section>

        <div class="heads-up" data-when="later">
            <span>HEADS UP</span>
            <p>Our clock starts when documents are in, so the deal can't move until then. You can upload or send the owner's link anytime
                from the deal's card on your board.</p>
        </div>

        <div class="submit-foot method-foot">
            <a href="{{ route('portal.deals.index', ['deal' => $deal->id]) }}" class="portal-btn portal-btn-ghost">← Back to deal info</a>
            <button type="submit" class="portal-btn submit-cta">
                <span data-when="link">Send link &amp; finish →</span>
                <span data-when="later">Finish without documents →</span>
            </button>
        </div>
    </form>

    <div class="submit-form" data-when="now">
        @include('affiliate-portal.deals.upload-inline')
    </div>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('js/affiliate-portal/deal-upload.js') }}?v={{ filemtime(public_path('js/affiliate-portal/deal-upload.js')) }}"></script>
@endpush
