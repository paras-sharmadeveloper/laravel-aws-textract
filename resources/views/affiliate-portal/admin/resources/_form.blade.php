{{-- Add / edit a portal resource. $resource is null when adding. --}}
@php
    use App\Models\AffiliatePortal\PortalResource;
    $type = old('type', $resource?->type ?? 'file');
@endphp
<div class="form-grid" data-resource-form>
    <div class="field">
        <label for="title">Title</label>
        <input id="title" name="title" class="input" required maxlength="255" value="{{ old('title', $resource?->title) }}" placeholder="e.g. Merchant one-pager">
        @error('title')<span class="error-text">{{ $message }}</span>@enderror
    </div>
    <div class="field">
        <label for="section">Section</label>
        <select id="section" name="section" class="input">
            @foreach (PortalResource::SECTIONS as $key => $label)
                <option value="{{ $key }}" @selected(old('section', $resource?->section) === $key)>{{ $label }}</option>
            @endforeach
        </select>
        @error('section')<span class="error-text">{{ $message }}</span>@enderror
    </div>
    <div class="field field-wide">
        <label for="description">Short description <span class="muted">(optional)</span></label>
        <input id="description" name="description" class="input" maxlength="500" value="{{ old('description', $resource?->description) }}" placeholder="One line shown under the title">
        @error('description')<span class="error-text">{{ $message }}</span>@enderror
    </div>
    <div class="field">
        <label for="type">Type</label>
        <select id="type" name="type" class="input" data-type>
            @foreach (PortalResource::TYPES as $key => $label)
                <option value="{{ $key }}" @selected($type === $key)>{{ $label }}</option>
            @endforeach
        </select>
        @error('type')<span class="error-text">{{ $message }}</span>@enderror
    </div>
    <div class="field">
        <label for="sort_order">Order <span class="muted">(optional)</span></label>
        <input id="sort_order" name="sort_order" type="number" min="0" max="9999" class="input" value="{{ old('sort_order', $resource?->sort_order ?? 0) }}">
        <span class="help">Lower numbers show first within the section.</span>
        @error('sort_order')<span class="error-text">{{ $message }}</span>@enderror
    </div>

    <div class="field field-wide" data-for="file" @if ($type !== 'file') hidden @endif>
        <span class="res-label" id="fileLabel">File</span>
        <label class="res-drop" data-drop>
            <input id="file" name="file" type="file" class="res-drop-input" title=""
                accept=".{{ implode(',.', PortalResource::EXTENSIONS) }}" aria-labelledby="fileLabel" aria-describedby="fileMeta">
            <span class="res-drop-icon" aria-hidden="true">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 16V4M7 9l5-5 5 5"></path><path d="M4 16v3a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-3"></path></svg>
            </span>
            <span class="res-drop-text">
                <strong data-drop-name>{{ $resource?->file_path ? $resource->file_name : 'Choose a file or drag it here' }}</strong>
                <span data-drop-meta id="fileMeta">{{ $resource?->file_path ? $resource->extension() . ' · ' . $resource->sizeLabel() . ' · choose another file to replace it' : strtoupper(implode(', ', PortalResource::EXTENSIONS)) . ' · up to ' . (PortalResource::MAX_KB / 1024) . 'MB' }}</span>
            </span>
            <span class="btn btn-sm res-drop-btn" aria-hidden="true">{{ $resource?->file_path ? 'Replace' : 'Choose file' }}</span>
        </label>
        @if ($resource?->file_path)
            <span class="help"><a href="{{ route('admin.resources.file', $resource) }}" style="text-decoration: underline">Download the current file</a></span>
        @endif
        @error('file')<span class="error-text">{{ $message }}</span>@enderror
    </div>
    <div class="field field-wide" data-for="link" @if ($type !== 'link') hidden @endif>
        <label for="url">Link</label>
        <input id="url" name="url" type="url" class="input" maxlength="2000" value="{{ old('url', $resource?->url) }}" placeholder="https://">
        @error('url')<span class="error-text">{{ $message }}</span>@enderror
    </div>
    <div class="field field-wide" data-for="text" @if ($type !== 'text') hidden @endif>
        <label for="body">Text</label>
        <textarea id="body" name="body" rows="8" class="input input-area" maxlength="20000" placeholder="Plain text. Blank lines start a new paragraph.">{{ old('body', $resource?->body) }}</textarea>
        @error('body')<span class="error-text">{{ $message }}</span>@enderror
    </div>
</div>
<div style="display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap; margin-top: 20px">
    <label class="check">
        <input type="hidden" name="is_published" value="0">
        <input type="checkbox" name="is_published" value="1" @checked(old('is_published', $resource?->is_published ?? true))>
        Show to affiliates
    </label>
    <div style="display: flex; gap: 10px">
        @if ($resource)
            <a href="{{ route('admin.resources.index') }}" class="btn">Cancel</a>
        @endif
        <button type="submit" class="btn btn-primary">{{ $resource ? 'Save changes' : 'Add resource' }}</button>
    </div>
</div>

<script>
    document.querySelectorAll('[data-resource-form]').forEach(function(form) {
        const select = form.querySelector('[data-type]');
        select.addEventListener('change', function() {
            form.querySelectorAll('[data-for]').forEach(f => f.hidden = f.dataset.for !== select.value);
        });

        const drop = form.querySelector('[data-drop]');
        const input = drop.querySelector('input[type=file]');
        const name = drop.querySelector('[data-drop-name]');
        const meta = drop.querySelector('[data-drop-meta]');
        const size = b => b >= 1048576 ? (b / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB';

        input.addEventListener('change', function() {
            const file = input.files[0];
            if (!file) return;
            name.textContent = file.name;
            meta.textContent = size(file.size) + ' · ready to upload';
            drop.classList.add('has-file');
        });
        ['dragenter', 'dragover'].forEach(t => drop.addEventListener(t, e => { e.preventDefault(); drop.classList.add('is-over'); }));
        ['dragleave', 'drop'].forEach(t => drop.addEventListener(t, () => drop.classList.remove('is-over')));
        drop.addEventListener('drop', function(e) {
            e.preventDefault();
            if (!e.dataTransfer.files.length) return;
            input.files = e.dataTransfer.files;
            input.dispatchEvent(new Event('change'));
        });
    });
</script>
