{{--
    Step 3 "Documents". Files go straight to S3 (presigned), one request per file, so each one
    shows its own progress and error. "Finish later" emails the owner a secure link instead.
    With $portal = true it is the affiliate uploading for the merchant (affiliate portal).
--}}
@php
    use App\Models\MerchantApplication\Application;
    use App\Support\UploadFields;

    $files = $application->files->groupBy('field');
    $progress = $application->documentProgress();
    $isNew = $application->new_location;
    $months = collect([3, 2, 1])->map(fn($n) => now(config('merchant-application.timezone'))->startOfMonth()->subMonthsNoOverflow($n)->format('M'));
    $fields = collect(Application::DOCUMENTS)->map(fn($doc, $field) => [
        'label' => $doc['label'],
        'ext' => UploadFields::FIELDS[$field]['ext'],
        'multi' => UploadFields::FIELDS[$field]['multi'],
        'max' => UploadFields::FIELDS[$field]['max'],
    ]);
    $uploaded = collect($progress)->sum('uploaded');
    $needed = collect($progress)->sum('needed');
    $portal = $portal ?? false;
    $route = fn($name) => route(($portal ? 'portal.applications.' : 'apply.') . $name, $application);
    $tz = config('merchant-application.timezone');
    $checkIcon = '<svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="#121E18" stroke-width="4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12l5 5L20 7"></path></svg>';
@endphp

<div class="shell ma-docs" id="docsStep" data-fields='@json($fields)' data-progress='@json(['sections' => $progress, 'complete' => $application->hasRequiredDocuments()])'
    data-max-bytes="{{ UploadFields::MAX_BYTES }}"
    data-presign-url="{{ $route('presign') }}"
    data-files-url="{{ $route('files.store') }}"
    data-new-location-url="{{ $route('new-location') }}"
    data-submit-url="{{ $route('submit') }}">

    <div class="app-card ma-card">
        @unless ($portal)
        @include('merchant-application.partials.stepper', ['current' => 3])

        <div class="ma-step-head">
            <div class="step-title">
                <div><span class="step-num">03</span>
                    <h3>Documents</h3>
                </div>
            </div>
            <p class="ma-sub">Your agreement is signed. Upload your documents to finish. Everything you upload is saved
                as you go.</p>
        </div>
        @endunless

        @if ($application->documents_method === 'later' && $application->upload_link_sent_at)
            <div class="alert ma-info" role="status">
                <span>We emailed a secure upload link to {{ $application->owner_email }} on
                    {{ $application->upload_link_sent_at->timezone($tz)->format('M j') }}.
                    It works until {{ $application->upload_token_expires_at?->timezone($tz)->format('M j') }}.
                    {{ $portal ? 'The owner can still use it, and you can upload here too.' : 'You can also upload here now.' }}</span>
            </div>
        @endif

        <noscript>
            <div class="alert alert-error">Uploading needs JavaScript. Turn it on, or use the button below to
                {{ $portal ? 'email the owner a secure link' : 'get a secure link by email' }}.</div>
        </noscript>

        <div class="alert alert-error" id="docsError" role="alert" hidden></div>

        {{-- Required --}}
        <div class="step">
            <div class="ma-label-row ma-docs-head">
                <h3 class="ma-h3">Required documents</h3>
                <div class="toggle-wrap">
                    <span id="newLocationLabel">New location?</span>
                    <div class="toggle" role="group" aria-labelledby="newLocationLabel">
                        <button type="button" data-new="0" aria-pressed="{{ $isNew ? 'false' : 'true' }}">No</button>
                        <button type="button" data-new="1" aria-pressed="{{ $isNew ? 'true' : 'false' }}">Yes</button>
                    </div>
                </div>
            </div>

            <div class="field">
                <div class="field-label">Owner ID <span class="req">*</span></div>
                @include('merchant-application.partials.upload-zone', ['field' => 'driving_license', 'title' => "Driver's license, front and back (each owner)", 'hint' => null, 'files' => $files['driving_license'] ?? []])
            </div>

            <div class="grid-2" data-show="statements" @if ($isNew) hidden @endif>
                @foreach (['statement_bank' => ['Bank statements', 'Last 3 months · one file per month', 'Upload bank statements'], 'statement_ccp' => ['Processing statements', 'Last 3 months from your current processor · one file per month', 'Upload processing statements']] as $field => [$title, $sub, $cta])
                    <div class="bank-box ma-box">
                        <div class="ma-box-head">
                            <div class="bank-title">{{ $title }} <span class="req">*</span></div>
                            <span class="ma-count"><span data-count="{{ $field }}">{{ $progress[$field]['uploaded'] ?? 0 }}</span> of 3 uploaded</span>
                        </div>
                        <div class="sub">{{ $sub }}</div>
                        <div class="ma-months" data-months="{{ $field }}" aria-hidden="true">
                            @foreach ($months as $i => $month)
                                <div class="{{ ($progress[$field]['uploaded'] ?? 0) > $i ? 'on' : '' }}"><span></span>{{ $month }}</div>
                            @endforeach
                        </div>
                        @include('merchant-application.partials.upload-zone', ['field' => $field, 'title' => $cta, 'hint' => null, 'files' => $files[$field] ?? [], 'light' => true])
                    </div>
                @endforeach
            </div>

            <div class="field" data-show="projections" @if (!$isNew) hidden @endif>
                <div class="field-label">1st Year Projections <span class="req">*</span></div>
                <div class="sub">New location with no statement history yet: upload {{ $portal ? 'their' : 'your' }} projections in place of bank and
                    processing statements.</div>
                @include('merchant-application.partials.upload-zone', ['field' => 'projections', 'title' => 'Upload 1st Year Projections', 'hint' => null, 'files' => $files['projections'] ?? []])
            </div>
        </div>

        <div class="rule"></div>

        {{-- Recommended --}}
        <div class="step">
            <div class="step-title">
                <div>
                    <h3>Recommended</h3>
                </div>
                <span class="tag">SPEEDS UP APPROVAL</span>
            </div>
            <div class="grid-2">
                @foreach (['bank_doc' => ['Voided check', 'Voided check or bank letter'], 'tax_doc' => ['Tax ID', 'Business certificate or EIN letter'], 'pictures' => ['Current POS', 'Pictures of your current POS system'], 'other_doc' => ['Anything else', 'Other supporting documents']] as $field => [$label, $title])
                    <div class="field">
                        <div class="field-label">{{ $label }}</div>
                        @include('merchant-application.partials.upload-zone', ['field' => $field, 'title' => $title, 'hint' => UploadFields::FIELDS[$field]['multi'] ? 'multiple files' : null, 'files' => $files[$field] ?? []])
                    </div>
                @endforeach
            </div>
        </div>

        @if ($portal)
            <form method="POST" action="{{ $route('send-link') }}" class="ma-actions ma-later" data-later-form>
                @csrf
                <p>Missing a few? We'll email {{ $application->owner_email }} a secure link for the rest, good for
                    {{ config('merchant-application.upload_link_days') }} days. What you've uploaded stays saved.</p>
                <button type="submit" class="ma-btn-ghost">Email the owner a secure link</button>
            </form>
        @else
            <form method="POST" action="{{ $route('later') }}" class="ma-actions ma-later" data-later-form>
                @csrf
                <p>Don't have everything now? We'll email {{ $application->owner_email }} a secure link that works for
                    {{ config('merchant-application.upload_link_days') }} days. What you've uploaded stays saved.</p>
                <button type="submit" class="ma-btn-ghost">Finish later: email me a secure link</button>
            </form>
        @endif
    </div>

    {{-- Submit panel --}}
    <div class="submit-panel">
        <div class="submit-left">
            <div class="eyebrow">READY TO APPLY?</div>
            <div class="submit-heading">Complete the checklist, <em>then send it.</em></div>
            <ul class="checklist" id="checklist">
                @foreach (['driving_license' => 'Owner ID', 'statement_bank' => 'Bank statements (3)', 'statement_ccp' => 'Processing statements (3)', 'projections' => '1st Year Projections'] as $field => $label)
                    <li data-item="{{ $field }}" class="{{ ($progress[$field]['done'] ?? false) ? 'done' : '' }}"
                        @unless (isset($progress[$field])) hidden @endunless>
                        <span class="dot">{!! $checkIcon !!}</span><span>{{ $label }}</span>
                    </li>
                @endforeach
            </ul>
        </div>
        <div class="submit-right">
            <div class="score"><strong id="score">{{ $uploaded }}/{{ $needed }}</strong><span>required complete</span></div>
            <div class="bar">
                <div id="scoreBar" style="width: {{ $needed ? round($uploaded / $needed * 100) : 0 }}%"></div>
            </div>
            <button type="button" class="submit-btn" id="submitDocs" @disabled(!$application->hasRequiredDocuments())>
                <span class="spinner"></span>
                <span class="btn-text">{{ $portal ? 'Submit documents →' : 'Submit application →' }}</span>
            </button>
            <p class="submit-note" id="submitNote">{{ $portal ? 'Everything uploaded so far is saved on the application.' : "No cost to apply. You'll hear from us the same day." }}</p>
        </div>
    </div>
</div>
