{{--
    Submit a deal, step 1 (design: SubmitDeal.dc.html). The business comes from a Google search
    (name and address locked to the result) or is typed in by hand. The search needs JavaScript;
    without it, or without a Google key, the page starts in "enter it yourself" mode.
--}}
@extends('affiliate-portal.layout', ['styles' => ['portal-submit']])

@section('title', 'Submit a Referral')

@php
    use App\Models\AffiliatePortal\Deal;

    $mode = old('place_id') ? 'selected' : (old('business_name') || !$placesEnabled ? 'manual' : 'search');
    $minRating = number_format((float) config('affiliate-portal.min_rating'), 1);
    $phone = old('owner_phone');
    $phone = strlen((string) $phone) === 10 ? '(' . substr($phone, 0, 3) . ') ' . substr($phone, 3, 3) . '-' . substr($phone, 6) : $phone;
    $checks = [
        'not_submitted' => ['Not already submitted', 'We check no other affiliate has sent it.'],
        'funded_type' => ['Restaurant or bar', 'We check it matches the businesses we fund.'],
        'rating_ok' => [$minRating . '+ Google rating', 'We check its Google rating.'],
    ];
    $err = fn($field) => $errors->has($field) ? 'aria-invalid=true aria-describedby=' . $field . 'Error' : '';
@endphp

@section('content')
    <div class="portal-head">
        <div>
            <div class="portal-eyebrow">Step 1 of 2</div>
            <h1>Submit a Referral</h1>
        </div>
    </div>

    @include('affiliate-portal.deals.steps', ['step' => 1])

    @if ($errors->any())
        <div class="alert alert-error" role="alert" id="formErrors" tabindex="-1">
            <span>Check the highlighted fields: {{ $errors->first() }}</span>
        </div>
    @endif

    <form method="POST" action="{{ route('portal.deals.store') }}" class="submit-form" id="dealForm" novalidate
        data-mode="{{ $mode }}" data-search-url="{{ route('portal.places.search') }}" data-min-rating="{{ $minRating }}" data-rating="{{ $rating }}">
        @csrf
        <input type="hidden" name="send_agreement" id="sendAgreement" value="">
        <input type="hidden" name="place_id" id="placeId" value="{{ old('place_id') }}">

        <section class="submit-section">
            <div class="submit-section-head">
                <h2>Business</h2>
                <p>Search Google Maps by name or address. We check a few things automatically.</p>
            </div>

            {{-- Search --}}
            <div class="biz-search" data-show="search results" @unless (in_array($mode, ['search', 'results'])) hidden @endunless>
                <div class="submit-field">
                    <div class="submit-label-row">
                        <label for="bizQuery">Search for the business <span class="req">*</span></label>
                        <span class="portal-muted">Search by name or address. <button type="button" class="link-btn" data-manual>Can't find it? Enter it yourself</button></span>
                    </div>
                    <div class="biz-search-box">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"></circle><path d="M20 20l-3.5-3.5"></path></svg>
                        <input id="bizQuery" type="text" autocomplete="off" placeholder="Restaurant or bar name, or its address"
                            role="combobox" aria-expanded="false" aria-controls="bizResults" aria-autocomplete="list">
                    </div>
                    <div class="biz-results" id="bizResults" role="listbox" aria-label="Matching businesses" hidden></div>
                    <div class="biz-status portal-muted" id="bizStatus" role="status" aria-live="polite"></div>
                </div>
            </div>

            {{-- Business fields: locked to the Google result, or typed in --}}
            <div class="submit-grid" data-show="selected manual" @unless (in_array($mode, ['selected', 'manual'])) hidden @endunless>
                <div class="submit-field">
                    <div class="submit-label-row">
                        <label for="businessName">Business name <span class="req">*</span></label>
                        @if ($placesEnabled)
                            <button type="button" class="link-btn" data-search data-show="manual" @if ($mode !== 'manual') hidden @endif>Search for it instead</button>
                        @endif
                    </div>
                    <div class="locked-row">
                        <input id="businessName" name="business_name" type="text" class="portal-input" value="{{ old('business_name') }}"
                            placeholder="Name on the storefront" maxlength="255" required @readonly($mode === 'selected') {!! $err('business_name') !!}>
                        <button type="button" class="portal-btn" data-search data-show="selected" @if ($mode !== 'selected') hidden @endif>Change</button>
                    </div>
                    @error('business_name')<div class="portal-error" id="business_nameError">{{ $message }}</div>@enderror
                </div>
                <div class="submit-field">
                    <label for="address">Address <span class="req">*</span></label>
                    <input id="address" name="address" type="text" class="portal-input" value="{{ old('address') }}" placeholder="Street, city, state"
                        maxlength="500" required @readonly($mode === 'selected') {!! $err('address') !!}>
                    @error('address')<div class="portal-error" id="addressError">{{ $message }}</div>@enderror
                </div>
                <div class="submit-field">
                    <label for="businessType">Business type <span class="req">*</span></label>
                    <select id="businessType" name="business_type" class="portal-input" required {!! $err('business_type') !!}>
                        <option value="">Choose a type</option>
                        @foreach (Deal::BUSINESS_TYPES as $type)
                            <option value="{{ $type }}" @selected(old('business_type') === $type)>{{ $type }}</option>
                        @endforeach
                    </select>
                    @error('business_type')<div class="portal-error" id="business_typeError">{{ $message }}</div>@enderror
                </div>
                <div class="submit-field">
                    <label for="locations">Locations <span class="req">*</span></label>
                    <input id="locations" name="locations" type="number" min="1" max="1000" class="portal-input" value="{{ old('locations', 1) }}" required {!! $err('locations') !!}>
                    @error('locations')<div class="portal-error" id="locationsError">{{ $message }}</div>@enderror
                </div>
            </div>

            {{-- Automatic checks --}}
            <div class="check-grid" id="checks">
                @foreach ($checks as $key => [$title, $pending])
                    <div class="check-card" data-check="{{ $key }}" data-state="{{ $mode === 'manual' ? 'later' : 'waiting' }}">
                        <span class="check-icon" aria-hidden="true"></span>
                        <div>
                            <strong>{{ $title }}</strong>
                            <span data-check-text>{{ $mode === 'manual' ? 'We check this after you submit.' : ($mode === 'selected' ? 'Checked when you picked the business.' : $pending) }}</span>
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="rating-tip" id="ratingTip" hidden>
                <span>HOW TO GET IT TO {{ $minRating }}</span>
                <p>We look for {{ rtrim(rtrim($minRating, '0'), '.') }} stars or higher. The owner can raise the rating by asking happy regulars, friends,
                    family and new customers to leave 5-star Google reviews. A handful of new reviews often moves it quickly.</p>
            </div>
        </section>

        <section class="submit-section">
            <div class="submit-section-head">
                <h2>Owner</h2>
                <p>Who runs it and how we reach them.</p>
            </div>
            <div class="submit-grid">
                <div class="submit-field">
                    <label for="ownerFirst">First name <span class="req">*</span></label>
                    <input id="ownerFirst" name="owner_first_name" type="text" class="portal-input" value="{{ old('owner_first_name') }}" placeholder="First name" autocomplete="off" maxlength="100" required {!! $err('owner_first_name') !!}>
                    @error('owner_first_name')<div class="portal-error" id="owner_first_nameError">{{ $message }}</div>@enderror
                </div>
                <div class="submit-field">
                    <label for="ownerLast">Last name <span class="req">*</span></label>
                    <input id="ownerLast" name="owner_last_name" type="text" class="portal-input" value="{{ old('owner_last_name') }}" placeholder="Last name" autocomplete="off" maxlength="100" required {!! $err('owner_last_name') !!}>
                    @error('owner_last_name')<div class="portal-error" id="owner_last_nameError">{{ $message }}</div>@enderror
                </div>
                <div class="submit-field">
                    <label for="ownerPhone">Cell phone <span class="req">*</span></label>
                    <div class="phone-row">
                        <span aria-hidden="true">+1</span>
                        <input id="ownerPhone" name="owner_phone" type="tel" inputmode="tel" class="portal-input" value="{{ $phone }}" placeholder="10-digit cell" autocomplete="off" required {!! $err('owner_phone') !!}>
                    </div>
                    @error('owner_phone')<div class="portal-error" id="owner_phoneError">{{ $message }}</div>@enderror
                </div>
                <div class="submit-field">
                    <label for="ownerEmail">Email <span class="req">*</span></label>
                    <input id="ownerEmail" name="owner_email" type="email" class="portal-input" value="{{ old('owner_email') }}" placeholder="owner@business.com" autocomplete="off" maxlength="255" required {!! $err('owner_email') !!}>
                    @error('owner_email')<div class="portal-error" id="owner_emailError">{{ $message }}</div>@enderror
                </div>
            </div>
        </section>

        <section class="submit-section">
            <div class="submit-section-head">
                <h2>Quick check</h2>
                <p>Both should be yes for us to move fast.</p>
            </div>
            <div class="submit-grid">
                <label class="tick-card">
                    <input type="checkbox" name="card_sales_50k" value="1" @checked(old('card_sales_50k'))>
                    <span><strong>$50K+ a month in card sales</strong><span>Across all of their locations.</span></span>
                </label>
                <label class="tick-card">
                    <input type="checkbox" name="open_to_switch" value="1" @checked(old('open_to_switch'))>
                    <span><strong>Open to switching processing &amp; POS to DPS</strong><span>On our cash discount program.</span></span>
                </label>
            </div>
        </section>

        <section class="submit-section">
            <div class="submit-section-head">
                <h2>Notes</h2>
                <p>Optional. Anything that helps us on the first call.</p>
            </div>
            <div class="submit-field">
                <label for="notes">Notes for the DPS team</label>
                <textarea id="notes" name="notes" rows="4" class="portal-input" maxlength="2000"
                    placeholder="Best time to reach the owner, what they need the funding for, anything to know before we call.">{{ old('notes') }}</textarea>
            </div>
        </section>

        <div class="submit-foot">
            <span class="portal-muted" id="continueHint">The deal is saved and credited to you as soon as you continue.</span>
            <button type="submit" class="portal-btn submit-cta" id="continueBtn">Save &amp; continue to documents →</button>
        </div>
    </form>

    @includeWhen($asksAgreement, 'affiliate-portal.deals.agreement-popup')
@endsection

@push('scripts')
    <script src="{{ asset('js/affiliate-portal/submit-deal.js') }}?v={{ filemtime(public_path('js/affiliate-portal/submit-deal.js')) }}"></script>
@endpush
