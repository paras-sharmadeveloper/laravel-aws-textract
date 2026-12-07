{{-- One upload area for a document section. $field, $title, $hint, $files (existing ApplicationFile rows) --}}
@php
    $config = \App\Support\UploadFields::FIELDS[$field];
    $types = collect($config['ext'])->reject(fn($e) => in_array($e, ['jpeg', 'heif']))->map(fn($e) => strtoupper($e))->implode(', ');
@endphp
<div class="ma-zone" data-zone="{{ $field }}">
    <label class="upload {{ ($light ?? false) ? 'light' : '' }}">
        <input type="file" class="sr-only" data-input="{{ $field }}" @if ($config['multi']) multiple @endif
            accept="{{ collect($config['ext'])->map(fn($e) => '.' . $e)->implode(',') }}">
        <div class="upload-icon">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"
                stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M12 16V4M7 9l5-5 5 5"></path>
                <path d="M4 16v3a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-3"></path>
            </svg>
        </div>
        <div class="upload-copy">
            <span class="upload-title">{{ $title }}</span>
            <span class="upload-hint">{{ $types }} · 10MB{{ $config['multi'] ? ' per file' : '' }}{{ $hint ? ' · ' . $hint : '' }}</span>
        </div>
    </label>
    <div class="file-list" data-list="{{ $field }}" aria-live="polite">
        @foreach ($files as $file)
            <span class="chip chip-done" data-file-id="{{ $file->id }}">
                <span>{{ $file->original_name }}</span><em>{{ $file->sizeLabel() }} · Uploaded</em>
                <button type="button" data-remove aria-label="Remove {{ $file->original_name }}">×</button>
            </span>
        @endforeach
    </div>
</div>
