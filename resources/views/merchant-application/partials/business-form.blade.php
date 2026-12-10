{{--
    Step 1 "Your business" form. New applications post from / and /{affiliate-slug};
    $application is set when the applicant goes back from Step 2 to change the details.
--}}
@php
    $application ??= null;
    $minRating = (float) config('merchant-application.min_rating');
    $saved = $application ? [
        'place_id' => $application->place_id,
        'place_name' => $application->business_name,
        'place_address' => $application->address,
        'place_rating' => $application->google_rating,
        'establishment_type' => $application->establishment_type,
        'locations' => $application->locations,
        'owner_first_name' => $application->owner_first_name,
        'owner_last_name' => $application->owner_last_name,
        'owner_phone' => $application->owner_phone,
        'owner_email' => $application->owner_email,
        'amount_requested' => $application->amount_requested ? number_format($application->amount_requested) : null,
    ] : [];
    $val = fn(string $key, $default = null) => old($key, $saved[$key] ?? $default);
    $hasPlace = filled($val('place_id'));
    $checkIcon = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12l5 5L20 7"></path></svg>';
@endphp
<form method="POST" action="{{ $application ? route('apply.update', $application) : route('apply.store') }}" id="businessForm" class="shell app-card ma-card" novalidate
    data-search-url="{{ route('apply.search') }}" data-check-url="{{ route('apply.check') }}" data-min-rating="{{ $minRating }}"
    data-eligible-types='@json(config('merchant-application.eligible_types'))'>
    @csrf
    @if ($application)
        @method('PUT')
    @endif
    <input type="hidden" name="affiliate" value="{{ $affiliate?->slug }}">
    <input type="hidden" name="place_id" id="placeId" value="{{ $val('place_id') }}">
    {{-- Shown back after a failed submit only; the server reloads the place from Google --}}
    <input type="hidden" name="place_name" id="placeName" value="{{ $val('place_name') }}">
    <input type="hidden" name="place_address" id="placeAddress" value="{{ $val('place_address') }}">
    <input type="hidden" name="place_rating" id="placeRating" value="{{ $val('place_rating') }}">

    @include('merchant-application.partials.stepper', ['current' => 1])

    @if ($errors->any())
        <div class="alert alert-error" role="alert" id="formErrors" tabindex="-1">
            <span>
                <strong>Please check the form.</strong>
                @foreach (['business', 'pipeline'] as $key)
                    @if ($errors->has($key))
                        <br>{{ $errors->first($key) }}
                    @endif
                @endforeach
            </span>
        </div>
    @endif

    {{-- 01 Business --}}
    <div class="step">
        <div class="ma-step-head">
            <div class="step-title">
                <div><span class="step-num">01</span>
                    <h3>Your business</h3>
                </div>
            </div>
            <p class="ma-sub">Search by your business name or address.</p>
        </div>

        {{-- Search: empty / loading / results / no results / error --}}
        <div class="field ma-search" id="searchBlock" @if ($hasPlace) hidden @endif data-state="empty">
            <div class="ma-label-row">
                <label for="businessSearch">Search for the business <span class="req">*</span></label>
                <span class="ma-sub">Restaurants, bars and cafés in the USA</span>
            </div>
            <div class="ma-search-box">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                    stroke-linecap="round" aria-hidden="true">
                    <circle cx="11" cy="11" r="7"></circle>
                    <path d="M20 20l-4-4"></path>
                </svg>
                <input id="businessSearch" type="text" autocomplete="off" spellcheck="false"
                    placeholder="Restaurant or bar name, or its address" role="combobox" aria-autocomplete="list"
                    aria-expanded="false" aria-controls="searchResults" aria-describedby="searchStatus">
                <span class="ma-search-spinner" aria-hidden="true"></span>
            </div>
            <div class="ma-results" id="searchPanel" hidden>
                <ul id="searchResults" role="listbox" aria-label="Matching businesses"></ul>
                <div class="ma-results-msg" id="searchMessage" hidden></div>
                <div class="ma-results-foot">Restaurants and bars only · Google Maps</div>
            </div>
            <div id="searchStatus" class="sr-only" aria-live="polite"></div>
            @error('business')
                <span class="ma-error">{{ $message }}</span>
            @enderror
        </div>

        {{-- Selected: name and address locked to Google --}}
        <div class="grid-2 ma-selected" id="selectedBlock" @if (!$hasPlace) hidden @endif>
            <div class="field">
                <span class="field-label">Business name <span class="req">*</span></span>
                <div class="ma-locked-row">
                    <span class="ma-locked" id="selectedName">{{ $val('place_name') }}</span>
                    <button type="button" class="ma-btn-dark" id="changeBusiness">Change</button>
                </div>
            </div>
            <div class="field">
                <span class="field-label">Address <span class="req">*</span></span>
                <span class="ma-locked" id="selectedAddress">{{ $val('place_address') }}</span>
            </div>
        </div>

        <div class="grid-2">
            <div class="field">
                <label for="establishmentType">Establishment type <span class="req">*</span></label>
                <select id="establishmentType" name="establishment_type" class="input ma-select" required
                    @error('establishment_type') aria-invalid="true" aria-describedby="establishmentTypeError" @enderror>
                    <option value="">Choose a type</option>
                    @foreach (config('merchant-application.establishment_types') as $type)
                        <option value="{{ $type }}" @selected($val('establishment_type') === $type)>{{ $type }}</option>
                    @endforeach
                </select>
                @error('establishment_type')
                    <span class="ma-error" id="establishmentTypeError">{{ $message }}</span>
                @enderror
            </div>
            <div class="field">
                <label for="locations">Locations <span class="req">*</span></label>
                <input id="locations" name="locations" type="number" min="1" max="1000" step="1" class="input"
                    required value="{{ $val('locations', 1) }}"
                    @error('locations') aria-invalid="true" aria-describedby="locationsError" @enderror>
                @error('locations')
                    <span class="ma-error" id="locationsError">{{ $message }}</span>
                @enderror
            </div>
        </div>

        {{-- Eligibility checks --}}
        <ul class="ma-checks" aria-label="Eligibility checks">
            <li class="ma-check" id="checkRating" data-state="waiting">
                <span class="ma-check-dot">{!! $checkIcon !!}</span>
                <div>
                    <strong data-title>{{ number_format($minRating, 1) }}+ Google rating</strong>
                    <span data-text>We check its Google rating.</span>
                </div>
            </li>
            <li class="ma-check" id="checkExisting" data-state="{{ $errors->has('existing') ? 'fail' : 'waiting' }}" aria-live="polite">
                <span class="ma-check-dot">{!! $checkIcon !!}</span>
                <div>
                    <strong data-title>{{ $errors->has('existing') ? 'Already in our system' : 'Not already in our system' }}</strong>
                    <span data-text>{{ $errors->first('existing') ?: 'We check this business is not already with us.' }}</span>
                </div>
            </li>
            <li class="ma-check" id="checkType" data-state="waiting">
                <span class="ma-check-dot">{!! $checkIcon !!}</span>
                <div>
                    <strong data-title>Eligible type</strong>
                    <span data-text>We check it matches the businesses we fund.</span>
                </div>
            </li>
            <li class="ma-check" id="checkPipeline" data-state="{{ $errors->has('pipeline') ? 'fail' : 'waiting' }}">
                <span class="ma-check-dot">{!! $checkIcon !!}</span>
                <div>
                    <strong data-title>Not in our sales pipeline</strong>
                    <span data-text>{{ $errors->first('pipeline') ?: 'We check this when you continue.' }}</span>
                </div>
            </li>
        </ul>

        <div class="ma-help" id="ratingHelp" hidden>
            <span class="ma-help-title">HOW TO GET IT TO {{ number_format($minRating, 1) }}</span>
            <span>We look for {{ rtrim(rtrim(number_format($minRating, 1), '0'), '.') }} stars or higher. The owner can raise
                the rating by asking happy regulars, friends, family and new customers to leave 5-star Google reviews. A
                handful of new reviews often moves it quickly.</span>
        </div>
    </div>

    {{-- 02 Owner --}}
    <div class="step">
        <div class="ma-step-head">
            <div class="step-title">
                <div><span class="step-num">02</span>
                    <h3>Owner</h3>
                </div>
            </div>
            <p class="ma-sub">The person who will sign the application.</p>
        </div>

        <div class="grid-2">
            @foreach ([
        ['owner_first_name', 'ownerFirstName', 'First name', 'text', 'given-name', 'First name'],
        ['owner_last_name', 'ownerLastName', 'Last name', 'text', 'family-name', 'Last name'],
    ] as [$name, $id, $label, $type, $auto, $placeholder])
                <div class="field">
                    <label for="{{ $id }}">{{ $label }} <span class="req">*</span></label>
                    <input id="{{ $id }}" name="{{ $name }}" type="{{ $type }}" class="input" required
                        maxlength="100" autocomplete="{{ $auto }}" placeholder="{{ $placeholder }}"
                        value="{{ $val($name) }}"
                        @error($name) aria-invalid="true" aria-describedby="{{ $id }}Error" @enderror>
                    @error($name)
                        <span class="ma-error" id="{{ $id }}Error">{{ $message }}</span>
                    @enderror
                </div>
            @endforeach
            <div class="field">
                <label for="ownerPhone">Cell phone <span class="req">*</span></label>
                <div class="phone">
                    <div class="phone-prefix">+1</div>
                    <input id="ownerPhone" name="owner_phone" type="tel" inputmode="numeric" required
                        maxlength="14" autocomplete="tel-national" placeholder="10-digit cell"
                        value="{{ $val('owner_phone') }}"
                        @error('owner_phone') aria-invalid="true" aria-describedby="ownerPhoneError" @enderror>
                </div>
                @error('owner_phone')
                    <span class="ma-error" id="ownerPhoneError">{{ $message }}</span>
                @enderror
            </div>
            <div class="field">
                <label for="ownerEmail">Email <span class="req">*</span></label>
                <input id="ownerEmail" name="owner_email" type="email" class="input" required maxlength="255"
                    autocomplete="email" placeholder="you@business.com" value="{{ $val('owner_email') }}"
                    @error('owner_email') aria-invalid="true" aria-describedby="ownerEmailError" @enderror>
                @error('owner_email')
                    <span class="ma-error" id="ownerEmailError">{{ $message }}</span>
                @enderror
            </div>
            <div class="field ma-field-wide">
                <label for="amountRequested">Amount requested <span class="req">*</span></label>
                <div class="phone">
                    <div class="phone-prefix">$</div>
                    <input id="amountRequested" name="amount_requested" type="text" inputmode="numeric" required
                        maxlength="12" autocomplete="off" placeholder="e.g. 50,000"
                        value="{{ $val('amount_requested') }}"
                        @error('amount_requested') aria-invalid="true" aria-describedby="amountRequestedError" @enderror>
                </div>
                @error('amount_requested')
                    <span class="ma-error" id="amountRequestedError">{{ $message }}</span>
                @enderror
            </div>
        </div>
    </div>

    <div class="ma-actions">
        @if ($application)
            <p>Changing these details prepares a new agreement for you to sign.
                <a href="{{ route('apply.show', $application) }}" class="ma-text-link">Keep them and go back to the agreement</a></p>
        @else
            <p>That's all we need to prepare your application. Tax ID and other details come later.</p>
        @endif
        <button type="submit" class="ma-btn-primary" id="continueBtn" disabled>
            <span class="ma-btn-spinner" aria-hidden="true"></span>
            <span data-label>Continue to review &amp; sign →</span>
        </button>
    </div>
    <p class="ma-hint" id="continueHint" aria-live="polite"></p>
</form>
