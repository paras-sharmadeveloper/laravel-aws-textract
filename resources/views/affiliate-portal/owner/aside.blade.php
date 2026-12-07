{{-- Owner's upload link: a note under the submit button. The link itself cannot remove files. --}}
@php $referrer = $deal->affiliate?->name; @endphp
<div class="missing-box">
    <strong>Uploaded the wrong file?</strong>
    <span>Files can't be removed from this link. Let {{ $referrer ?: 'the person who sent you this link' }} know before you submit; they can remove it for you.</span>
</div>
