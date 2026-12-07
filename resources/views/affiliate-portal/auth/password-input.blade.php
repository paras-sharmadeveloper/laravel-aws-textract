{{-- Password box with a show/hide button: $id, $name, $placeholder, $autocomplete --}}
<div class="portal-password">
    <input id="{{ $id }}" name="{{ $name }}" type="password" class="portal-input" placeholder="{{ $placeholder ?? 'Password' }}"
        autocomplete="{{ $autocomplete ?? 'current-password' }}" required @error($name) aria-invalid="true" aria-describedby="{{ $id }}Error" @enderror>
    <button type="button" data-toggle-password="{{ $id }}" aria-label="Show password" aria-pressed="false">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"></path>
            <circle cx="12" cy="12" r="3"></circle>
        </svg>
    </button>
</div>
@error($name)
    <div class="portal-error" id="{{ $id }}Error">{{ $message }}</div>
@enderror
