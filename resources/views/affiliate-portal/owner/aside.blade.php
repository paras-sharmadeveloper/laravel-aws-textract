{{-- Owner's upload link: a note under the submit button about removing files --}}
@php
    $referrer = $deal->affiliate?->name ?: 'the person who sent you this link';
    $fromReferrer = $deal->documents->where('uploaded_by', '!=', 'owner')->isNotEmpty();
@endphp
<div class="missing-box">
    <strong>Uploaded the wrong file?</strong>
    <span>Press × next to it to remove it, then upload the right one. You can do this until you submit.</span>
    @if ($fromReferrer)
        <span class="portal-muted">Files {{ $referrer }} added for you can't be removed here; ask them if one is wrong.</span>
    @endif
</div>
