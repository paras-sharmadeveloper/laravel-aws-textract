{{--
    Submit a deal, step 2 "Upload now" (design: SubmitUpload.dc.html). Each file is its own request
    to the server, so every file shows its own progress and error. Submit unlocks when every
    required document is in. Without JavaScript each section still uploads through a plain form.
--}}
@extends('affiliate-portal.layout', ['styles' => ['portal-submit']])

@section('title', 'Upload documents · ' . $deal->business_name)

@php
    use App\Models\AffiliatePortal\DealDocument;

    $tz = config('merchant-application.timezone');
    $files = $deal->documents->groupBy('category');
    $progress = $deal->documentProgress();
    $uploaded = $deal->requiredUploaded();
    $total = $deal->requiredTotal();
    $months = collect([3, 2, 1])->map(fn($n) => now($tz)->startOfMonth()->subMonthsNoOverflow($n)->format('M'));
    $maxKb = (int) config('affiliate-portal.max_upload_kb');
    $types = fn($category) => strtoupper(implode(', ', array_diff(DealDocument::CATEGORIES[$category]['ext'], ['jpeg', 'heif'])));
    $categories = collect(DealDocument::CATEGORIES)->map(fn($c) => ['label' => $c['label'], 'ext' => $c['ext'], 'max' => $c['max']]);
    $sections = [
        'owner_id' => ['Owner ID', "Driver's license or passport.", true],
        'bank' => ['Bank statements', 'Last 3 full months, one file per month. You can drop them all at once.', true],
        'processing' => ['Processing statements', 'Last 3 months from their current processor, one file per month.', true],
        'projections' => ['1st Year Projections', 'New location with no statement history yet: upload projections in place of bank and processing statements.', true],
        'recommended' => ['Recommended', 'Voided check or bank letter · Tax ID / EIN letter · Photos of the current POS · Anything else. Drop them together; we sort them on our side.', false],
    ];
    $summary = ['owner_id' => 'Owner ID', 'bank' => 'Bank statements', 'processing' => 'Processing statements', 'projections' => '1st Year Projections'];
    $fileIcon = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"></path><path d="M14 3v5h5"></path></svg>';
    $uploadIcon = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 16V4M7 9l5-5 5 5"></path><path d="M4 20h16"></path></svg>';
@endphp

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

    <div class="upload-layout" id="dealUpload" data-categories='@json($categories)' data-max-kb="{{ $maxKb }}"
        data-files-url="{{ route('portal.deals.files.store', $deal) }}"
        data-new-location-url="{{ route('portal.deals.new-location', $deal) }}">

        <div class="upload-main">
            <div class="alert alert-error" id="uploadError" role="alert" hidden></div>

            <div class="newloc-bar">
                <span id="newLocLabel">Is this a new location with no statement history?</span>
                <form method="POST" action="{{ route('portal.deals.new-location', $deal) }}" class="toggle-pill" role="group" aria-labelledby="newLocLabel">
                    @csrf
                    @method('PUT')
                    <button type="submit" name="new_location" value="0" data-new="0" aria-pressed="{{ $deal->new_location ? 'false' : 'true' }}">No</button>
                    <button type="submit" name="new_location" value="1" data-new="1" aria-pressed="{{ $deal->new_location ? 'true' : 'false' }}">Yes</button>
                </form>
            </div>

            @foreach ($sections as $category => [$title, $sub, $required])
                @php
                    $isStatement = in_array($category, ['bank', 'processing'], true);
                    $hidden = $required && !isset($progress[$category]);
                @endphp
                <section class="submit-section upload-section" data-category="{{ $category }}" @if ($hidden) hidden @endif>
                    <div class="upload-section-head">
                        <div>
                            <h2>{{ $title }} @if ($required)<span class="req">*</span>@else<span class="method-tag outline">SPEEDS UP APPROVAL</span>@endif</h2>
                            <span class="portal-muted">{{ $sub }}</span>
                        </div>
                        @if ($required)
                            <strong class="upload-count" data-count="{{ $category }}">{{ $progress[$category]['have'] ?? 0 }} of {{ $progress[$category]['need'] ?? ($isStatement ? 3 : 1) }}</strong>
                        @endif
                    </div>

                    @if ($isStatement)
                        <div class="month-chips" data-months="{{ $category }}" aria-hidden="true">
                            @foreach ($months as $i => $month)
                                <span class="{{ ($progress[$category]['have'] ?? 0) > $i ? 'on' : '' }}"><i></i>{{ $month }}</span>
                            @endforeach
                        </div>
                    @endif

                    <ul class="file-list" data-list="{{ $category }}">
                        @foreach ($files[$category] ?? [] as $document)
                            <li class="file-row is-done" data-id="{{ $document->id }}">
                                <span class="file-icon">{!! $fileIcon !!}</span>
                                <span class="file-main"><strong>{{ $document->original_name }}</strong><span>{{ $document->sizeLabel() }}</span></span>
                                <span class="file-state">Uploaded</span>
                                <form method="POST" action="{{ route('portal.deals.files.destroy', [$deal, $document->id]) }}">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="file-remove" aria-label="Remove {{ $document->original_name }}">×</button>
                                </form>
                            </li>
                        @endforeach
                    </ul>

                    <form method="POST" action="{{ route('portal.deals.files.store', $deal) }}" enctype="multipart/form-data" class="drop-form">
                        @csrf
                        <input type="hidden" name="category" value="{{ $category }}">
                        <label class="drop-zone">
                            <input type="file" name="file" data-input="{{ $category }}" multiple
                                accept="{{ collect(DealDocument::CATEGORIES[$category]['ext'])->map(fn($e) => '.' . $e)->join(',') }}">
                            <span class="drop-icon">{!! $uploadIcon !!}</span>
                            <span><strong>{{ $category === 'recommended' ? 'Add recommended documents' : 'Drag files here or click to browse' }}</strong>
                                <span>{{ $types($category) }} · 10MB per file{{ $category === 'recommended' ? ' · optional' : '' }}</span></span>
                        </label>
                        <noscript><button type="submit" class="portal-btn">Upload</button></noscript>
                    </form>
                </section>
            @endforeach
        </div>

        <aside class="upload-aside">
            <div class="score-card">
                <span>REQUIRED</span>
                <div><strong id="score">{{ $uploaded }}/{{ $total }}</strong> uploaded</div>
                <div class="score-bar"><i id="scoreBar" style="width: {{ $total ? round($uploaded / $total * 100) : 0 }}%"></i></div>
            </div>

            <ul class="slot-list" id="slotList">
                @foreach ($summary as $category => $label)
                    @php
                        $slot = $progress[$category] ?? null;
                        $state = !$slot ? '' : ($slot['have'] >= $slot['need'] ? 'is-done' : ($slot['have'] ? 'is-part' : 'is-missing'));
                    @endphp
                    <li data-slot="{{ $category }}" class="{{ $state }}" @unless ($slot) hidden @endunless>
                        <span><i aria-hidden="true"></i>{{ $label }}</span>
                        <strong>{{ $slot ? ($slot['have'] >= $slot['need'] ? 'Done' : $slot['have'] . ' of ' . $slot['need']) : '' }}</strong>
                    </li>
                @endforeach
            </ul>

            <form method="POST" action="{{ route('portal.deals.submit', $deal) }}" id="submitForm">
                @csrf
                <button type="submit" class="portal-btn submit-docs" id="submitDocs" @disabled(!$deal->hasAllRequiredDocuments())>Submit documents</button>
            </form>
            <span class="portal-muted center" id="submitNote">{{ $deal->hasAllRequiredDocuments() ? 'Everything is in. Submit to move the deal to Docs In.' : "Unlocks at {$total} of {$total}. Everything uploaded so far is saved on the deal." }}</span>

            <div class="missing-box">
                <strong>Missing a few?</strong>
                <span>Send the owner a secure link for the missing files.</span>
                <form method="POST" action="{{ route('portal.deals.resend', $deal) }}">
                    @csrf
                    <button type="submit" class="link-btn">Email the owner a link for the rest</button>
                </form>
                @if ($deal->owner_link_sent_at)
                    <span class="portal-muted">Last sent {{ $deal->owner_link_sent_at->timezone($tz)->format('M j') }}{{ $deal->owner_link_opened_at ? ' · opened' : ' · not opened yet' }}</span>
                @endif
            </div>
        </aside>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('js/affiliate-portal/deal-upload.js') }}?v={{ filemtime(public_path('js/affiliate-portal/deal-upload.js')) }}"></script>
@endpush
