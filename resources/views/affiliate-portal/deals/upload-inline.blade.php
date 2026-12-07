{{--
    Step 2 "Upload them now", in place on the Documents page (design: SubmitDocs.dc.html, "Required").
    A compact row per document type; same contract as upload-panel.blade.php, so deal-upload.js drives
    both (per-file progress, remove, New location, Submit unlocks when every required file is in).
    Needs: $deal (with documents).
--}}
@php
    use App\Models\AffiliatePortal\DealDocument;

    $progress = $deal->documentProgress();
    $uploaded = $deal->requiredUploaded();
    $total = $deal->requiredTotal();
    $maxKb = (int) config('affiliate-portal.max_upload_kb');
    $files = $deal->documents->groupBy('category');
    $categories = collect(DealDocument::CATEGORIES)->map(fn($c) => ['label' => $c['label'], 'ext' => $c['ext'], 'max' => $c['max']]);
    $types = fn($category) => strtoupper(implode(', ', array_diff(DealDocument::CATEGORIES[$category]['ext'], ['jpeg', 'heif'])));
    $rows = [
        'owner_id' => ['Owner ID', "Driver's license or passport · " . $types('owner_id'), 'wide'],
        'bank' => ['Bank statements', 'Last 3 months · one file per month', ''],
        'processing' => ['Processing statements', 'Last 3 months · one file per month', ''],
        'projections' => ['1st Year Projections', 'New location with no statement history · ' . $types('projections'), 'wide'],
    ];
    $readyNote = 'Everything is in. Submit to move the deal to Docs In.';
    $fileIcon = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"></path><path d="M14 3v5h5"></path></svg>';
    $uploadIcon = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 16V4M7 9l5-5 5 5"></path><path d="M4 20h16"></path></svg>';

@endphp

<section class="submit-section docs-required" id="dealUpload" aria-labelledby="requiredTitle"
    data-categories='@json($categories)' data-max-kb="{{ $maxKb }}"
    data-files-url="{{ route('portal.deals.files.store', $deal) }}" data-ready-note="{{ $readyNote }}"
    data-removable data-new-location-url="{{ route('portal.deals.new-location', $deal) }}">

    <div class="docs-required-head">
        <div class="submit-section-head">
            <h2 id="requiredTitle">Required</h2>
            <p>{{ $deal->new_location ? 'Owner ID plus 1st Year Projections.' : 'Owner ID plus 3 months of each statement.' }}</p>
        </div>
        <div class="docs-newloc">
            <span id="newLocLabel">New location?</span>
            <form method="POST" action="{{ route('portal.deals.new-location', $deal) }}" class="toggle-pill" role="group" aria-labelledby="newLocLabel">
                @csrf
                @method('PUT')
                <button type="submit" name="new_location" value="0" data-new="0" aria-pressed="{{ $deal->new_location ? 'false' : 'true' }}">No</button>
                <button type="submit" name="new_location" value="1" data-new="1" aria-pressed="{{ $deal->new_location ? 'true' : 'false' }}">Yes</button>
            </form>
        </div>
    </div>

    <div class="alert alert-error" id="uploadError" role="alert" hidden></div>

    <div class="docs-grid">
        @foreach ($rows as $category => [$title, $sub, $wide])
            <div class="docs-item {{ $wide ? 'is-wide' : '' }}" data-category="{{ $category }}" @unless (isset($progress[$category])) hidden @endunless>
                <form method="POST" action="{{ route('portal.deals.files.store', $deal) }}" enctype="multipart/form-data" class="drop-form">
                    @csrf
                    <input type="hidden" name="category" value="{{ $category }}">
                    <label class="drop-zone docs-zone">
                        <input type="file" name="file" data-input="{{ $category }}" multiple
                            accept="{{ collect(DealDocument::CATEGORIES[$category]['ext'])->map(fn($e) => '.' . $e)->join(',') }}">
                        <span class="drop-icon">{!! $uploadIcon !!}</span>
                        <span class="docs-text"><strong>{{ $title }}</strong><span>{{ $sub }}</span></span>
                        <strong class="docs-count" data-count="{{ $category }}">{{ ($progress[$category]['have'] ?? 0) . ' of ' . ($progress[$category]['need'] ?? 0) }}</strong>
                    </label>
                    <noscript><button type="submit" class="portal-btn">Upload</button></noscript>
                </form>
                @include('affiliate-portal.deals.upload-inline-files', ['category' => $category])
            </div>
        @endforeach
    </div>

    <div class="docs-recommended">
        <div class="docs-rec-head"><strong>Recommended</strong><span class="method-tag outline">SPEEDS UP APPROVAL</span></div>
        <p class="portal-muted">Voided check or bank letter · Tax ID (EIN letter) · Photos of current POS · Anything else</p>
        <div class="docs-item is-wide" data-category="recommended">
            <form method="POST" action="{{ route('portal.deals.files.store', $deal) }}" enctype="multipart/form-data" class="drop-form">
                @csrf
                <input type="hidden" name="category" value="recommended">
                <label class="drop-zone docs-zone">
                    <input type="file" name="file" data-input="recommended" multiple
                        accept="{{ collect(DealDocument::CATEGORIES['recommended']['ext'])->map(fn($e) => '.' . $e)->join(',') }}">
                    <span class="drop-icon">{!! $uploadIcon !!}</span>
                    <span class="docs-text"><strong>Add recommended documents</strong><span>Drop any of the above here. We sort them on our side.</span></span>
                </label>
                <noscript><button type="submit" class="portal-btn">Upload</button></noscript>
            </form>
            @include('affiliate-portal.deals.upload-inline-files', ['category' => 'recommended'])
        </div>
    </div>
</section>

<div class="submit-foot docs-foot">
    <a href="{{ route('portal.deals.index', ['deal' => $deal->id]) }}" class="portal-btn portal-btn-ghost">← Back to deal info</a>
    <div class="docs-submit">
        <span class="docs-score"><strong id="score">{{ $uploaded }}/{{ $total }}</strong> required in
            <span class="score-bar" aria-hidden="true"><i id="scoreBar" style="width: {{ $total ? round($uploaded / $total * 100) : 0 }}%"></i></span></span>
        <form method="POST" action="{{ route('portal.deals.submit', $deal) }}" id="submitForm">
            @csrf
            <button type="submit" class="portal-btn submit-cta" id="submitDocs" @disabled(!$deal->hasAllRequiredDocuments())>Submit documents →</button>
        </form>
    </div>
</div>
<p class="portal-muted docs-note" id="submitNote">{{ $deal->hasAllRequiredDocuments() ? $readyNote : "Unlocks at {$total} of {$total}. Everything uploaded so far is saved on the deal." }}</p>
