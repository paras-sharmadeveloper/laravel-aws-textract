{{-- Files already on the deal for one category (used by upload-inline). deal-upload.js re-renders this list. --}}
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
