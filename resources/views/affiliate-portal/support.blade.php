{{--
    Support (design: Support.dc.html): a request form (category, related deal, message, optional
    screenshot) and a side panel with the rep and quick links. The form is a normal multipart POST.
    [TODO] Tickets are saved but nobody is emailed yet (support address not decided).
--}}
@extends('affiliate-portal.layout', ['styles' => ['portal-submit', 'portal-support']])

@section('title', 'Support')

@php
    use App\Models\AffiliatePortal\SupportTicket;

    $rep = config('affiliate-portal.rep');
    $placeholder = str_contains((string) $rep['name'], '[');
    $err = fn($field) => $errors->has($field) ? 'aria-invalid=true aria-describedby=' . $field . 'Error' : '';
    $quick = [
        ['Where is my deal?', 'Check My deals', route('portal.deals.index')],
        ['When am I paid?', 'See Commissions', route('portal.commissions')],
        ['Who qualifies?', 'See Resources', route('portal.resources')],
    ];
@endphp

@section('content')
    <div class="portal-head">
        <div>
            <div class="portal-eyebrow">Help</div>
            <h1>Support</h1>
        </div>
    </div>

    <div class="support-layout">
        <section class="submit-section support-form-card" aria-labelledby="supportTitle">
            <div class="submit-section-head">
                <h2 id="supportTitle">Request support</h2>
                <p>We reply to your account email the same business day.</p>
            </div>

            <form method="POST" action="{{ route('portal.support.store') }}" enctype="multipart/form-data" class="support-form" id="supportForm" novalidate>
                @csrf
                <div class="submit-grid">
                    <div class="submit-field">
                        <label for="cat">What do you need help with? <span class="req">*</span></label>
                        <select id="cat" name="category" class="portal-input" required {!! $err('category') !!}>
                            <option value="">Choose a category</option>
                            @foreach (SupportTicket::CATEGORIES as $category)
                                <option value="{{ $category }}" @selected(old('category') === $category)>{{ $category }}</option>
                            @endforeach
                        </select>
                        @error('category')<div class="portal-error" id="categoryError">{{ $message }}</div>@enderror
                    </div>
                    <div class="submit-field">
                        <label for="deal">Related deal (optional)</label>
                        <select id="deal" name="deal_id" class="portal-input" {!! $err('deal_id') !!}>
                            <option value="">None</option>
                            @foreach ($deals as $deal)
                                <option value="{{ $deal->id }}" @selected((string) old('deal_id', request('deal')) === (string) $deal->id)>{{ $deal->business_name }}</option>
                            @endforeach
                        </select>
                        @error('deal_id')<div class="portal-error" id="deal_idError">{{ $message }}</div>@enderror
                    </div>
                </div>

                <div class="submit-field">
                    <label for="msg">Message <span class="req">*</span></label>
                    <div class="support-message">
                        <textarea id="msg" name="message" rows="8" maxlength="5000" placeholder="Tell us how we can help." required {!! $err('message') !!}>{{ old('message') }}</textarea>
                        <div class="support-message-bar">
                            <label class="support-attach">
                                <input type="file" name="screenshot" id="shot" accept=".jpg,.jpeg,.png,.webp,.pdf" {!! $err('screenshot') !!}>
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12.5l-8.5 8.5a5 5 0 0 1-7-7L14 5.5a3.3 3.3 0 0 1 4.7 4.7l-8.5 8.5a1.7 1.7 0 0 1-2.4-2.4l7.8-7.8"></path></svg>
                                <span id="shotLabel">Attach a screenshot</span>
                            </label>
                            <span class="support-count" id="msgCount" aria-live="polite">{{ mb_strlen((string) old('message')) }} / 5000</span>
                        </div>
                    </div>
                    <span class="portal-muted">Screenshot is optional: JPG, PNG, WEBP or PDF, up to 10MB.</span>
                    @error('message')<div class="portal-error" id="messageError">{{ $message }}</div>@enderror
                    @error('screenshot')<div class="portal-error" id="screenshotError">{{ $message }}</div>@enderror
                </div>

                <div><button type="submit" class="portal-btn support-send" id="supportSend">Send message</button></div>
            </form>
        </section>

        <aside class="support-aside">
            <div class="support-rep">
                <span class="support-kicker">NEED IT FASTER?</span>
                <strong>{{ $placeholder ? 'Talk to your DPS rep' : 'Talk to ' . $rep['name'] }}</strong>
                <span>
                    <a href="tel:{{ preg_replace('/[^\d+]/', '', (string) $rep['phone']) }}">{{ $rep['phone'] }}</a> ·
                    <a href="mailto:{{ $rep['email'] }}">{{ $rep['email'] }}</a>
                </span>
                <a href="{{ route('portal.calls.show') }}" class="support-call">Book a call</a>
            </div>
            <div class="support-quick">
                <span class="support-kicker">QUICK ANSWERS</span>
                @foreach ($quick as [$question, $label, $href])
                    <a href="{{ $href }}">{{ $question }} {{ $label }}</a>
                @endforeach
            </div>
        </aside>
    </div>
@endsection

@push('scripts')
    <script>
        (function() {
            const msg = document.getElementById('msg');
            const count = document.getElementById('msgCount');
            msg.addEventListener('input', function() {
                count.textContent = msg.value.length + ' / 5000';
            });

            const shot = document.getElementById('shot');
            const label = document.getElementById('shotLabel');
            shot.addEventListener('change', function() {
                const file = shot.files[0];
                label.textContent = file ? file.name : 'Attach a screenshot';
            });

            document.getElementById('supportForm').addEventListener('submit', function() {
                const button = document.getElementById('supportSend');
                button.disabled = true;
                button.textContent = 'Sending…';
            });
            window.addEventListener('pageshow', function() {
                const button = document.getElementById('supportSend');
                button.disabled = false;
                button.textContent = 'Send message';
            });

            const error = document.querySelector('[aria-invalid="true"]');
            if (error) error.focus();
        })();
    </script>
@endpush
